import { adminLanguage } from './adminLanguage';
import * as en from './languages/en';
import * as de from './languages/de';

const catalog = adminLanguage === 'de' ? de : en;

export const copy = catalog.messages;
export const securityActivityLabels = catalog.securityActivityLabels;
export const securityStatusLabels = catalog.securityStatusLabels;
export const siteAppearanceChoices = catalog.appearanceChoices;

export const standardThemeDescriptions = catalog.standardThemeDescriptions;
