import { adminLanguage } from './adminLanguage';
import { copy } from './copy';

const germanPackageDiagnostics: Record<string, string> = {
  'Unsupported host API version.': 'Die Host-API-Version wird nicht unterstützt.',
  'Deactivate the active version first.': 'Deaktiviere zuerst die aktive Version.',
  'Deactivate the active theme package first.': 'Deaktiviere zuerst das aktive Theme-Paket.',
  'Package identifier or version is already reserved, or the catalog is full.':
    'Die Paketkennung oder Version ist bereits vergeben, oder der Katalog ist voll.',
  'The extension version is not registered.': 'Diese Erweiterungsversion ist nicht registriert.',
  'The action does not match the current extension state.': 'Die Aktion passt nicht zum aktuellen Erweiterungsstatus.',
  'Activation requires compatible dependencies and explicit permission.':
    'Für die Aktivierung sind kompatible Abhängigkeiten und eine ausdrückliche Berechtigung erforderlich.',
  'This extension requires an unsupported host API.': 'Diese Erweiterung benötigt eine nicht unterstützte Host-API.',
  'Deactivate the dependent extensions first.': 'Deaktiviere zuerst die abhängigen Erweiterungen.',
};

export function localizePackageDiagnostic(message: string): string {
  if (adminLanguage === 'en') return message;
  const dependency = /^Requires an active ([a-z0-9.-]+) ([0-9.]+)\.$/.exec(message);
  if (dependency) return `Erfordert die aktive Erweiterung ${dependency[1]} in Version ${dependency[2]}.`;
  return Object.hasOwn(germanPackageDiagnostics, message)
    ? germanPackageDiagnostics[message]
    : copy.extensionPackageError;
}
