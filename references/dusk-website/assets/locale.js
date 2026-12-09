'use strict';
// No geo-IP, tracking, cookies, or storage. Respect browser language at entry only.
const preferred=(navigator.languages&&navigator.languages[0]||navigator.language||'en').toLowerCase();
location.replace((preferred.split('-')[0]==='de'?'de':'en')+'/index.html');
