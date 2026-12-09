import { useRef } from 'react';
import type { ReactNode } from 'react';

export function Globe() {
  return <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
    strokeWidth="1.6" aria-hidden="true">
    <circle cx="12" cy="12" r="9" />
    <path d="M3 12h18M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18Z" />
  </svg>;
}

export function PreferenceMenu({ label, summary, children }: { label: string; summary: ReactNode; children: ReactNode }) {
  const view = useRef<HTMLDetailsElement>(null);
  const control = useRef<HTMLElement>(null);

  return <details ref={view} className="preference-menu"
    onBlur={(event) => {
      if (event.relatedTarget instanceof Node && !event.currentTarget.contains(event.relatedTarget)) {
        event.currentTarget.open = false;
      }
    }}
    onKeyDown={(event) => {
      if (event.key === 'Escape' && view.current?.open) {
        event.preventDefault();
        view.current.open = false;
        control.current?.focus();
      }
    }}>
    <summary ref={control} className="control cursor-pointer" aria-label={label}>{summary}</summary>
    <div className="preference-options">{children}</div>
  </details>;
}
