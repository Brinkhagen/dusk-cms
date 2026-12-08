import { SignIn } from './access';
import { createRoot } from 'react-dom/client';
import { adminLanguage } from './adminLanguage';
import { copy } from './copy';
import { App } from './App';
import { applyPreference, readPreference } from './appearance';
import './styles.css';

document.documentElement.lang = adminLanguage;
document.title = `${copy.administration} · DUSK`;
const preference = readPreference();
applyPreference(preference);
createRoot(document.getElementById('root')!).render(location.pathname === '/admin/login' ? <SignIn /> : <App initialPreference={preference} />);
