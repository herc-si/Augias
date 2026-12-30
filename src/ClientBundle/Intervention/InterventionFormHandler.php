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

namespace Augias\ClientBundle\Intervention;

use Augias\ClientBundle\Entity\Intervention;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\Translation\TranslatorInterface;
use function count;

/**
 * What the form says of the photographs, applied: those ticked go, those sent
 * are added. The caller saves.
 */
final readonly class InterventionFormHandler
{
    public function __construct(
        private InterventionPhotos $photos,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param FormInterface<covariant Intervention|null> $form
     *
     * @return bool false when a photograph is refused: the form says which rule
     */
    public function apply(FormInterface $form, Intervention $intervention): bool
    {
        $removed = [];
        $freed = 0;

        foreach ($form->get('photos') as $row) {
            // A checkbox hands over "1" here, not true.
            if ((bool) $row->get('remove')->getData()) {
                $photo = $row->getData();
                $removed[] = $photo;
                $freed += $photo->getSize();
            }
        }

        /** @var list<UploadedFile> $files */
        $files = $form->get('newPhotos')->getData() ?? [];

        if (count($intervention->getPhotos()) - count($removed) + count($files) > Intervention::MAX_PHOTOS) {
            return $this->refuse($form, 'client.intervention.photo.too_many');
        }

        try {
            $this->photos->add($intervention, $files, $freed);
        } catch (UnreadablePhoto) {
            return $this->refuse($form, 'client.intervention.photo.unreadable');
        } catch (NoRoomForPhotos $refused) {
            return $this->refuse($form, 'client.intervention.photo.no_room', [
                '%used%' => $refused->usage->usedMegabytes(),
                '%limit%' => $refused->usage->limitMegabytes(),
            ]);
        }

        foreach ($removed as $photo) {
            $intervention->removePhoto($photo);
        }

        return true;
    }

    /**
     * @param FormInterface<covariant Intervention|null> $form
     * @param array<string, int>                         $parameters
     */
    private function refuse(FormInterface $form, string $message, array $parameters = []): bool
    {
        $form->get('newPhotos')->addError(new FormError($this->translator->trans($message, ['%max%' => Intervention::MAX_PHOTOS] + $parameters)));

        return false;
    }
}
