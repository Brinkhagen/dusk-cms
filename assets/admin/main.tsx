import { SignIn } from './access';
import { createRoot } from 'react-dom/client';
import { App } from './App';
import { applyPreference, readPreference } from './appearance';
import './styles.css';

const preference = readPreference();
applyPreference(preference);
createRoot(document.getElementById('root')!).render(location.pathname === '/admin/login' ? <SignIn /> : <App initialPreference={preference} />);
