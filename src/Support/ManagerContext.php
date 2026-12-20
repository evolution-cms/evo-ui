<?php

namespace EvoUI\Support;

class ManagerContext
{
    public function language(): string
    {
        $language = session()->get('mgrUsrConfigSet.manager_language');

        if (is_string($language) && $language !== '') {
            return $language;
        }

        $configured = function_exists('evo') ? evo()->getConfig('manager_language') : null;

        return is_string($configured) && $configured !== '' ? $configured : 'en';
    }

    public function role(): ?int
    {
        $role = session()->get('mgrRole');

        return is_numeric($role) ? (int) $role : null;
    }

    public function can(string $ability): bool
    {
        $permissions = session()->get('mgrPermissions', []);

        if (is_array($permissions) && array_key_exists($ability, $permissions)) {
            return (bool) $permissions[$ability];
        }

        return function_exists('evo') && evo()->hasPermission($ability, 'mgr') === 1;
    }

    public function theme(): string
    {
        return match ($this->managerThemeStyle()) {
            'lightness' => 'evolightness',
            'light' => 'evolight',
            'darkness' => 'evodarkness',
            // Since Evolution 3.6 the "dark" mode darkens only the header and the tree; pages stay light.
            default => $this->darkModeKeepsPagesLight() ? 'evolight' : 'evodark',
        };
    }

    public function themeMode(?string $theme = null): string
    {
        return in_array($theme ?: $this->theme(), ['evodark', 'evodarkness'], true) ? 'dark' : 'light';
    }

    public function themeClasses(?string $theme = null): string
    {
        $theme = $theme ?: $this->theme();
        $classes = [$this->themeMode($theme)];

        if ($theme === 'evolightness') {
            $classes[] = 'lightness';
        }

        if ($theme === 'evodarkness') {
            $classes[] = 'darkness';
        }

        return implode(' ', $classes);
    }

    public function themeBackground(?string $theme = null): string
    {
        return match ($theme ?: $this->theme()) {
            'evolight', 'evolightness' => 'oklch(100% 0 0)',
            'evodarkness' => 'oklch(18.5% 0.012 265)',
            default => 'oklch(26.5% 0.011 265)',
        };
    }

    protected function managerThemeStyle(): string
    {
        $managerThemeModes = $this->managerThemeModes();
        $cookie = $this->themeModeCookie();
        $cookieMode = is_numeric($cookie) ? (int) $cookie : 0;

        if ($cookieMode > 0 && isset($managerThemeModes[$cookieMode])) {
            return $managerThemeModes[$cookieMode];
        }

        $systemMode = $this->systemThemeMode();

        if ($systemMode > 0 && isset($managerThemeModes[$systemMode])) {
            return $managerThemeModes[$systemMode];
        }

        return 'dark';
    }

    /** @return array<int, string> */
    protected function managerThemeModes(): array
    {
        return config('evo-ui.theme.manager_modes', ['', 'lightness', 'light', 'dark', 'darkness']);
    }

    protected function themeModeCookie(): mixed
    {
        $request = request();
        $cookie = is_object($request) && method_exists($request, 'cookie')
            ? $request->cookie('EVO_themeMode')
            : null;

        // The manager's script writes this cookie unencrypted, so the encrypted-cookie middleware drops it from the
        // request; the core reads $_COOKIE, and so must the module pages to follow the same switch.
        return $cookie ?? ($_COOKIE['EVO_themeMode'] ?? null);
    }

    protected function systemThemeMode(): int
    {
        return function_exists('evo') ? (int) evo()->getConfig('manager_theme_mode') : 0;
    }

    /** True on Evolution 3.6+, where the manager's "dark" mode darkens only the header and the tree. */
    public function darkModeKeepsPagesLight(): bool
    {
        $version = $this->coreVersion();

        return $version !== '' && version_compare($version, '3.6.0-dev', '>=');
    }

    protected function coreVersion(): string
    {
        if (!function_exists('evo')) {
            return '';
        }

        try {
            $version = evo()->getVersionData('version');
        } catch (\Throwable) {
            return '';
        }

        return is_string($version) ? $version : '';
    }
}
