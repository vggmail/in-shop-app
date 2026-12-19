<?php

/*
|--------------------------------------------------------------------------
| Domains
|--------------------------------------------------------------------------
|
| Which host serves which part of the platform.
|
|   central_host  posapp.ovinfinity.com   landing page + cafe signup
|   admin_host    admin.ovinfinity.com    platform Super Admin
|   base_domain   ovinfinity.com          every cafe: {cafe}.ovinfinity.com
|
| A cafe can also have its own domain (Super Admin > edit tenant > Custom domain).
|
| Local example (Chrome/Edge send *.localhost to this machine):
|   TENANCY_BASE_DOMAIN=localhost
|   TENANCY_CENTRAL_HOST=posapp.localhost
|   TENANCY_ADMIN_HOST=admin.localhost
|
| While these three are not all set, the app keeps its old behaviour
| (any subdomain is a cafe, everything is served on every host). That keeps a
| server whose .env has not been updated working exactly as before.
|
*/

$csv = fn ($value) => array_values(array_filter(array_map(
    fn ($item) => strtolower(trim($item)),
    explode(',', (string) $value)
)));

return [

    'base_domain' => strtolower((string) env('TENANCY_BASE_DOMAIN', '')),

    'central_host' => strtolower((string) env('TENANCY_CENTRAL_HOST', '')),

    'admin_host' => strtolower((string) env('TENANCY_ADMIN_HOST', '')),

    /*
    | true: central_host is also a cafe (the public demo). With central_host
    | retailapp.ovinfinity.com, /store-signup/{token} stays the signup of new stores and every
    | other page is the cafe "retailapp", created in the Super Admin panel.
    | Without such an active cafe the host is only the signup, as usual.
    */
    'demo_on_central' => (bool) env('TENANCY_DEMO_ON_CENTRAL', false),

    /*
    | Hosts that match none of the above (127.0.0.1, localhost, an unknown
    | domain) fall back to the first tenant, the way local development always
    | worked. Off by default outside the local environment: there an unknown
    | host gets a 404.
    */
    'local_fallback' => (bool) env('TENANCY_LOCAL_FALLBACK', env('APP_ENV', 'production') === 'local'),

    /*
    | Subdomains that can never be a cafe. Cafes share the company domain, so
    | the company site's and the hosting panel's subdomains are listed too.
    | Add more with TENANCY_RESERVED_SUBDOMAINS=blog,careers
    | The labels of central_host and admin_host are always reserved as well.
    */
    'reserved_subdomains' => array_values(array_unique(array_merge([
        'www', 'admin', 'posapp', 'app', 'api', 'localhost',
        'mail', 'webmail', 'email', 'smtp', 'imap', 'pop', 'pop3', 'mx',
        'ftp', 'sftp', 'ssh', 'cpanel', 'whm', 'webdisk', 'cpcalendars', 'cpcontacts',
        'autodiscover', 'autoconfig', 'ns', 'ns1', 'ns2', 'ns3', 'ns4', 'dns',
        'staging', 'stage', 'dev', 'test', 'demo', 'beta', 'preview',
        'static', 'cdn', 'assets', 'media', 'files', 'img', 'images',
        'blog', 'help', 'support', 'docs', 'status', 'billing', 'secure',
    ], $csv(env('TENANCY_RESERVED_SUBDOMAINS', ''))))),


    /*
    | How a new cafe's database is created (App\Tenancy\Provisioning).
    |   mysql  - CREATE DATABASE with the app's MySQL user (local, VPS)
    |   cpanel - cPanel UAPI, for shared cPanel hosting
    | Check the setup on the server with: php artisan tenants:check-provisioner
    */
    'database_provisioner' => env('TENANCY_DB_PROVISIONER', 'mysql'),

    'cpanel' => [
        // cPanel server host name, e.g. ovinfinity.com or the server name from the hosting welcome mail
        'host' => env('CPANEL_HOST'),
        'port' => (int) env('CPANEL_PORT', 2083),
        // cPanel account login name
        'username' => env('CPANEL_USERNAME'),
        // cPanel > Security > Manage API Tokens. Only in the server's .env, never in git.
        'token' => env('CPANEL_API_TOKEN'),
        // MySQL user that gets ALL PRIVILEGES on every new cafe database (the app's DB_USERNAME)
        'db_user' => env('CPANEL_DB_USER', env('DB_USERNAME')),
        'verify_ssl' => (bool) env('CPANEL_VERIFY_SSL', true),
        'timeout' => (int) env('CPANEL_TIMEOUT', 30),
    ],

];
