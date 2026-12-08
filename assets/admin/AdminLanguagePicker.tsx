import { useState } from 'react';
import { adminLanguage, parseAdminLanguage, storeAdminLanguage } from './adminLanguage';
import { copy } from './copy';

export function AdminLanguagePicker() {
  const [selection, setSelection] = useState(adminLanguage);
  const [error, setError] = useState(false);

  return (
    <form className="flex flex-wrap items-end gap-2" onSubmit={(event) => {
      event.preventDefault();
      if (selection === adminLanguage) return;
      if (storeAdminLanguage(selection)) {
        window.location.reload();
      } else {
        setError(true);
      }
    }}>
      <label className="grid gap-1 text-sm text-muted">
        {copy.language}
        <select className="control" value={selection} onChange={(event) => {
          setSelection(parseAdminLanguage(event.target.value));
          setError(false);
        }}>
          <option value="en" lang="en">English</option>
          <option value="de" lang="de">Deutsch</option>
        </select>
      </label>
      <button className="control" type="submit" disabled={selection === adminLanguage}>{copy.languageApply}</button>
      {error && <p role="alert">{copy.languageStorageUnavailable}</p>}
    </form>
  );
}
