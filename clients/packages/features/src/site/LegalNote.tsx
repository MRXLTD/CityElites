import { t } from '@collabhub/i18n';

const PAGES = { terms: ['/terms', 'setup.agreeTerms'], privacy: ['/privacy', 'setup.agreePrivacy'] } as const;

/** A sentence whose {terms} and {privacy} are links; they open in a tab of their own, so nothing typed is lost. */
export function LegalNote({ text }: { text: 'setup.agree' | 'join.privacy' | 'team.joinAgree' }) {
  return (
    <p className="text-sm text-fg-muted">
      {t(text)
        .split(/\{(terms|privacy)\}/)
        .map((part, i) => {
          if (i % 2 === 0) return part;
          const [href, words] = PAGES[part as keyof typeof PAGES];
          return (
            <a key={part} href={href} target="_blank" rel="noopener" className="text-fg underline underline-offset-4 outline-focus focus-visible:outline-2">
              {t(words)}
            </a>
          );
        })}
    </p>
  );
}
