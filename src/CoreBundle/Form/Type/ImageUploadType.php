<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\CoreBundle\Form\Type;

use Augias\SettingsBundle\Entity\Setting;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File as FileConstraint;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\UX\Dropzone\Form\DropzoneType;
use function is_string;

/**
 * @see \Augias\CoreBundle\Tests\Form\Type\ImageUploadTypeTest
 * @extends AbstractType<mixed>
 */
class ImageUploadType extends AbstractType
{
    /**
     * Allowed raster image MIME types. SVG is intentionally excluded as it can
     * contain executable JavaScript which would result in stored XSS when the
     * logo is rendered inline as a data: URI.
     */
    public const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    /**
     * A logo prints a few centimetres wide: 800 pixels are plenty. A larger
     * one is scaled down, keeping its proportions. Kept whole, a photo or a
     * print-quality PNG made every document of the company too large for mPDF
     * (recette, 21/12/2026), and it weighs on every page that shows it.
     */
    public const int MAX_WIDTH = 800;

    public const int MAX_HEIGHT = 400;

    public function __construct(
        private readonly ValidatorInterface $validator
    ) {
    }

    /**
     * "extension|base64", scaled down first if larger than MAX_WIDTH x MAX_HEIGHT.
     */
    public static function encode(string $path, string $extension): string
    {
        $content = (string) file_get_contents($path);
        $size = @getimagesize($path);

        if (false === $size || ! extension_loaded('gd')) {
            return $extension . '|' . base64_encode($content);
        }

        [$width, $height] = $size;
        $ratio = min(self::MAX_WIDTH / max(1, $width), self::MAX_HEIGHT / max(1, $height));

        if ($ratio >= 1) {
            return $extension . '|' . base64_encode($content);
        }

        $source = @imagecreatefromstring($content);

        if (false === $source) {
            return $extension . '|' . base64_encode($content);
        }

        $scaled = imagecreatetruecolor(max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
        // Transparency kept, for a PNG, GIF or WebP logo on a coloured header.
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        imagefill($scaled, 0, 0, (int) imagecolorallocatealpha($scaled, 255, 255, 255, 127));
        imagecopyresampled($scaled, $source, 0, 0, 0, 0, imagesx($scaled), imagesy($scaled), $width, $height);

        ob_start();

        if ('jpg' === $extension || 'jpeg' === $extension) {
            imagejpeg($scaled, null, 88);
            $extension = 'jpg';
        } else {
            // A scaled GIF or WebP becomes a PNG, which everything prints.
            imagepng($scaled, null, 9);
            $extension = 'png';
        }

        return $extension . '|' . base64_encode((string) ob_get_clean());
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $validator = $this->validator;

        $builder->addModelTransformer(new class($validator) implements DataTransformerInterface {
            private ?string $file = null;

            public function __construct(
                private readonly ValidatorInterface $validator
            ) {
            }

            public function transform(mixed $value): File
            {
                // The settings form hands the stored value itself, a string,
                // not the Setting. Only the Setting was remembered, so saving
                // the company tab without picking the image again stored null
                // and erased the logo (found 30/11/2026: no company on preprod
                // or app-test had one left).
                if ($value instanceof Setting) {
                    $this->file = $value->getValue();
                } elseif (is_string($value) && '' !== $value) {
                    $this->file = $value;
                }

                return new File('', false);
            }

            public function reverseTransform(mixed $value): ?string
            {
                if (null === $value && null !== $this->file) {
                    return $this->file;
                }

                if (! $value instanceof UploadedFile) {
                    return null;
                }

                if (! $value->isValid()) {
                    throw new TransformationFailedException($value->getErrorMessage());
                }

                $violations = $this->validator->validate($value, new FileConstraint(
                    mimeTypes: ImageUploadType::ALLOWED_MIME_TYPES,
                    mimeTypesMessage: 'The uploaded file must be a JPEG, PNG, GIF or WebP image.',
                ));

                if (count($violations) > 0) {
                    $exception = new TransformationFailedException($violations[0]->getMessage());
                    $exception->setInvalidMessage($violations[0]->getMessage());

                    throw $exception;
                }

                if (false === @getimagesize($value->getPathname())) {
                    $message = 'The uploaded file is not a valid image.';
                    $exception = new TransformationFailedException($message);
                    $exception->setInvalidMessage($message);

                    throw $exception;
                }

                return ImageUploadType::encode($value->getPathname(), (string) $value->guessExtension());
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        // The dropzone's own placeholder is a sentence in English, not a key:
        // it showed as such on every French settings page.
        $resolver->setDefaults([
            'attr' => [
                'placeholder' => 'form.image_upload.placeholder',
            ],
        ]);
    }

    #[Override]
    public function getParent(): string
    {
        return DropzoneType::class;
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'image_upload';
    }
}
