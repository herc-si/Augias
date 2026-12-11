import {type ReactNode} from 'react';
import useDocusaurusContext from '@docusaurus/useDocusaurusContext';
import Admonition from '@theme/Admonition';
import type {Outline} from './outline';

/**
 * The publisher's postal address, contact address and telephone number.
 *
 * The law wants them on the site HERC SI publishes; nothing wants them in a
 * public repository, where they would stay in the history and in every fork.
 * They are read from the environment when the site is built (see
 * docusaurus.config.ts and .github/workflows/docs.yml), and a build without
 * them says so on the page instead of inventing a value.
 */
type Field = 'address' | 'email' | 'phone';

type LegalIdentity = {address: string; email: string; phone: Outline | null};

function useLegalIdentity(): LegalIdentity {
  const {siteConfig} = useDocusaurusContext();

  return siteConfig.customFields?.legalIdentity as LegalIdentity;
}

const missing = <strong>[À COMPLÉTER]</strong>;

export function LegalField({name}: {name: Field}): ReactNode {
  const identity = useLegalIdentity();

  if (name === 'phone') {
    return identity.phone === null ? missing : <PhoneNumber outline={identity.phone} />;
  }

  const value = identity[name];
  if (value === '') {
    return missing;
  }

  if (name === 'email') {
    return <a href={`mailto:${value}`}>{value}</a>;
  }

  return <>{value}</>;
}

/** The number drawn at the size of the text around it, in its colour. */
function PhoneNumber({outline}: {outline: Outline}): ReactNode {
  return (
    <svg
      viewBox={outline.viewBox}
      role="img"
      aria-label="numéro de téléphone, affiché en image"
      style={{height: '0.95em', width: 'auto', verticalAlign: '-0.12em', fill: 'currentColor'}}>
      <g transform="scale(1,-1)">
        {outline.paths.map(({x, d}) => (
          <path key={x} transform={`translate(${x} 0)`} d={d} />
        ))}
      </g>
    </svg>
  );
}

/** Shown as long as one of the three is missing from the build. */
export function LegalIncompleteWarning({title, children}: {title: string; children: ReactNode}): ReactNode {
  const identity = useLegalIdentity();

  if (identity.address !== '' && identity.email !== '' && identity.phone !== null) {
    return null;
  }

  return (
    <Admonition type="warning" title={title}>
      {children}
    </Admonition>
  );
}
