# Hosting research and validation matrix
Documentation reviewed 2026-12-12; no provider installation performed.
| Source | Observation / decision |
|---|---|
| https://wordpress.org/about/requirements/ | PHP 8.3+, MariaDB 10.11+ or MySQL 8.4+, HTTPS recommended; align candidate floor |
| https://docs.hetzner.com/de/managed/webserver/php-configuration/ | PHP 8.3–8.5 available in documented managed profile; exact plan still to check |
| https://docs.cpanel.net/knowledge-base/general-systems-administration/supported-mysql-mariadb-versions/ | MariaDB 10.11 default; OS-specific options |
| https://www.ionos.de/hilfe/hosting/php-version-im-control-center-verwalten/aktive-php-version-anzeigen-oder-aendern/ | ordinary hosting PHP selection; locked managed plans differ |
| https://craftcms.com/docs/5.x/requirements | 256 MB PHP and Composer; target prebuilt 128 MB profile, unproven |
| https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Administration/Installation/SystemRequirements/Index.html | recommended 256 MB and 240 s execution; bounded jobs important |

Candidate real accounts: Hetzner webhosting and IONOS EU, cPanel North America, DirectAdmin, LiteSpeed and Asia-Pacific providers. No procurement authorized. Record exact plan, region, DB/runtime, extensions, memory/time/upload/disk, root/rewrite, shell restrictions, cron/mail, install/update/restore evidence. Test Apache/FPM, Apache/mod_php, Nginx/FPM, LiteSpeed, subdirectory and no-rewrite, public-only or verified deny layout, disabled proc_* and no Redis, 128/256 MB, 30/60 s. Pairwise hosting tests plus critical full runtime/DB matrix. Verify private sentinel denial, setup replay/concurrency, interruption recovery and manual signed update. Every provider result NOT_TESTED. Fail closed on unsafe configuration.
