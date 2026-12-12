# Hosting and installation contract

Target widest safe modern PHP hosting, not literally every web server. Minimum candidate PHP 8.3 (while supported), MariaDB 10.11 or MySQL 8.4, HTTPS, private writable storage, secure document root. Recommend PHP 8.4+ and supported DB LTS. Prebuilt ZIP includes dependencies/assets. No shell, root, Composer, Node, Redis, Docker, external account or daemon needed for normal use.

| Profile | Required verification |
|---|---|
| Apache + PHP-FPM / mod_php | rewrite and no-rewrite routing, subdirectory, public-only exposure |
| Nginx + PHP-FPM | panel-supported public root, private path denial |
| LiteSpeed | rewrite parity and private exposure checks |
| cPanel / Plesk / DirectAdmin | actual panel-only upload/extract, DB, setup secret, install/update/restore |
| low-cost shared | 128 MiB PHP memory target, 30 s request target, 250 MiB free before site data target; measure, not promise |
| VPS / managed | same package, optional worker/Redis/object storage, no changed semantics |

PHP capabilities: PDO mysql, mbstring, intl, openssl, sodium, fileinfo, session, DOM/XML, ZIP, ctype, tokenizer, iconv, Argon2id and GD or Imagick for image transforms; actual required vs optional verified at bootstrap. Diagnose absent features; never disable safety. Preflight checks runtime/DB version, privileges, HTTPS, trusted origin, storage permissions, rewrite, disk/memory/time/upload limit, clock, mail/cron availability. Optional jobs via hosting cron or bounded authenticated operator action; no long public request job; missing scheduler visibly disables scheduling promises.

Install: extract package outside public root; expose public/ only; alternative protected layout only if adversarial HTTP checks prove denial, otherwise stop. Owner writes random setup secret via panel, enters browser wizard; verify DB, lock migrations, create owner once, atomic config, remove grant, login. Interruption recovery reconciles durable state. Uninstall never deletes data by default. Manual signed package update via panel must be supported if web activation unavailable. Static-only hosts, obsolete PHP and hosts unable to protect private data unsupported.

Validation matrix: PHP 8.3/8.4/8.5/8.6 x MariaDB 10.11/11.4 and MySQL 8.4 initially in CI, actual providers separately tested on representative EU, North America, Asia and other markets where access available. Record provider/plan/date/limits, install, upgrade, rollback, restore, routing, HTTPS, proof of private denial. No provider certified yet. Recheck lifecycle before beta; decline end-of-life runtime.
