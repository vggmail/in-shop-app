<?php

namespace Tests\Feature\Layout;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Admin-panel theme (light / dark / system), the shared type scale and the
 * compact dashboard cards. The customer storefront must stay untouched.
 */
class ThemeAndTypographyTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        \App\Authorization\RolePermissionSync::run();
    }

    private function admin(): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Admin'])->id]);
    }

    private function page(string $path): string
    {
        return $this->actingAs($this->admin())->get($this->tenantUrl($this->cafe, $path))->assertOk()->getContent();
    }

    /** Admin pages built on layouts.admin / layouts.kds, plus the layouts themselves. */
    private function adminViews(): array
    {
        $root = resource_path('views');
        $files = [$root.'/layouts/admin.blade.php', $root.'/layouts/kds.blade.php'];
        foreach (['admin', 'tables', 'profile'] as $dir) {
            if (! is_dir("$root/$dir")) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir"));
            foreach ($it as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php')
                    && preg_match('/@extends\([\'"]layouts\.(admin|kds)[\'"]\)/', file_get_contents($file->getPathname()))) {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }

    public function test_theme_is_set_in_the_head_before_the_page_paints(): void
    {
        $html = $this->page('/cp/dashboard');

        $head = strstr($html, '</head>', true);
        $this->assertNotFalse($head);
        $this->assertStringContainsString("localStorage.getItem('app-theme')", $head, 'theme chosen before first paint');
        $this->assertStringContainsString('css/theme.css', $head);
        $this->assertLessThan(strpos($head, 'css/theme.css'), strpos($head, "localStorage.getItem('app-theme')"));
    }

    public function test_profile_menu_offers_light_dark_and_system(): void
    {
        $html = $this->page('/cp/dashboard');

        foreach (['light' => 'fa-sun', 'dark' => 'fa-moon', 'system' => 'fa-desktop'] as $mode => $icon) {
            $this->assertStringContainsString('data-theme-value="'.$mode.'"', $html);
            $this->assertStringContainsString($icon, $html);
        }
    }

    /** Writing into chart.options (Chart.js's proxy) recursed forever on the dashboard. */
    public function test_chart_recolouring_uses_the_raw_chart_config(): void
    {
        $src = file_get_contents(resource_path('views/partials/theme-script.blade.php'));

        $this->assertStringContainsString('chart.config.options', $src);
        $this->assertStringNotContainsString('var o = chart.options', $src);
    }

    public function test_customer_storefront_does_not_get_the_admin_theme(): void
    {
        $html = $this->get($this->tenantUrl($this->cafe, '/'))->assertOk()->getContent();

        $this->assertStringNotContainsString('css/theme.css', $html);
        $this->assertStringNotContainsString('data-theme-value=', $html);
    }

    public function test_dashboards_use_the_shared_compact_stat_card(): void
    {
        foreach (['/cp/dashboard?tab=classic', '/cp/dashboard?tab=analytics'] as $path) {
            $html = $this->page($path);

            $this->assertSame(4, substr_count($html, 'stat-card--kpi'), "4 KPI cards on {$path}");
            $this->assertSame(4, substr_count($html, 'class="stat-value"'), $path);
            $this->assertStringNotContainsString('icon-box', $html, $path);
            $this->assertStringNotContainsString('icon-wrapper', $html, $path);
        }
    }

    public function test_type_scale_and_card_styles_exist(): void
    {
        $css = file_get_contents(public_path('css/theme.css'));

        foreach (['2xs', 'xs', 'sm', 'md', 'base', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl'] as $step) {
            $this->assertMatchesRegularExpression('/--fs-'.$step.':\s*[0-9.]+rem;/', $css, "token --fs-{$step}");
            $this->assertStringContainsString('.fs-'.$step.' {', $css, "class .fs-{$step}");
        }
        foreach (['.stat-card {', '.stat-card .stat-icon', '.stat-card .stat-label', '.stat-card .stat-value', '.fw-800 {'] as $rule) {
            $this->assertStringContainsString($rule, $css);
        }
    }

    /** Bootstrap's own blue/cyan and solid status fills are mapped onto the app palette. */
    public function test_bootstrap_colours_follow_the_app_palette(): void
    {
        $css = file_get_contents(public_path('css/theme.css'));

        $this->assertStringContainsString('--bs-primary-rgb: 99, 102, 241;', $css);
        $this->assertStringContainsString('.text-primary { color: var(--app-secondary-text) !important; }', $css);
        foreach (['primary', 'success', 'warning', 'danger', 'info', 'secondary'] as $tone) {
            $this->assertMatchesRegularExpression('/\.badge:not\(\.position-absolute\):is\(\.bg-'.$tone.'/', $css, "soft {$tone} badge");
            $this->assertStringContainsString('.form-select:is(.bg-'.$tone.')', $css, "soft {$tone} status select");
        }

        // Counter / kitchen screens: no fixed light-only colours on their badges
        $cds = file_get_contents(resource_path('views/admin/cds/index.blade.php'));
        $kds = file_get_contents(resource_path('views/layouts/kds.blade.php'));
        foreach (['#166534', '#991b1b', '#e0e7ff', '#fef3c7', '#92400e'] as $hex) {
            $this->assertStringNotContainsString($hex, $cds.$kds, "hard-coded {$hex}");
        }
    }

    /** Every font size in the admin panel comes from the scale; no new one-off sizes. */
    public function test_admin_views_use_only_the_type_scale(): void
    {
        $css = file_get_contents(public_path('css/theme.css'));
        $offenders = [];

        foreach ($this->adminViews() as $file) {
            $src = file_get_contents($file);
            $src = preg_replace('/@media\s+print\s*\{(?:[^{}]|\{[^{}]*\})*\}/i', '', $src); // print styles keep their own sizes

            preg_match_all('/font-size\s*:\s*([0-9.]+(?:px|rem|em))/i', $src, $m);
            foreach ($m[1] as $size) {
                if ($size !== '5rem') { // large empty-state icons
                    $offenders[] = basename($file).": {$size}";
                }
            }

            preg_match_all('/(?:var\(--fs-|\bfs-)(2xs|xs|sm|md|base|lg|[2-6]?xl)\b/', $src, $used);
            foreach (array_unique($used[1]) as $step) {
                $this->assertStringContainsString('--fs-'.$step.':', $css, basename($file)." uses --fs-{$step}");
            }
        }

        $this->assertSame([], $offenders, 'hand-written font sizes: use a --fs-* token or .fs-* class');
    }
}
