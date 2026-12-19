<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Tenancy\HostResolver;
use App\Tenancy\StaffLogin;
use Illuminate\Console\Command;

class LoginLinks extends Command
{
    protected $signature = 'login:links';

    protected $description = 'Show the hidden login addresses of the Super Admin panel and of every cafe';

    public function handle(StaffLogin $login, HostResolver $hosts): int
    {
        $rows = [];

        if ($hosts->configured()) {
            $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
            $rows[] = ['Super Admin', $scheme.'://'.config('tenancy.admin_host').$login->path(StaffLogin::PANEL)];
        }

        foreach (Tenant::on('mysql')->orderBy('subdomain')->pluck('subdomain') as $subdomain) {
            // Without domains only the part after the host is certain
            $rows[] = [$subdomain, $hosts->configured() ? $login->urlForCafe($subdomain) : $login->path($subdomain)];
        }

        $this->table(['Login of', 'Address'], $rows);

        return self::SUCCESS;
    }
}
