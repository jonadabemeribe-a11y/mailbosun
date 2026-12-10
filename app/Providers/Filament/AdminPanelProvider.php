<?php

namespace App\Providers\Filament;

use App\Filament\InitialsAvatar;
use App\Filament\Search\MailGuardSearch;
use App\Guard\Edition;
use App\Http\Middleware\RequireTwoFactor;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** The MailBosun screen, at the root of its own address (e.g. security.example.com). Password plus authenticator code to get in. */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('guard')
            ->path('')
            ->login()
            ->brandName(config('guard.company').' MailBosun')
            ->brandLogo(fn () => new HtmlString('<span class="mg-brand"><img src="/images/mailbosun-mark.svg" alt=""><span><b>MailBosun</b><small>'.e(config('guard.company')).'</small></span></span>'))
            ->brandLogoHeight('2.6rem')
            ->breadcrumbs(false)
            ->favicon('/icons/favicon-64.png')
            // A dark security command centre: deep navy, sky-blue accent, calm status colours.
            ->colors(['primary' => Color::Sky, 'danger' => Color::Red, 'warning' => Color::Amber, 'success' => Color::Emerald, 'info' => Color::Indigo, 'gray' => Color::Slate])
            // Served from MailBosun itself: no outside font site to wait for.
            ->font('Inter', url: '/lib/fonts/inter.css?v=1', provider: LocalFontProvider::class)
            ->defaultAvatarProvider(InitialsAvatar::class)
            // Moving between pages swaps only the content (no blank reload of the whole screen); the full-screen
            // live map and file downloads still open as whole pages.
            ->spa()
            ->spaUrlExceptions(['*/live', '*/reports/pdf*'])
            ->darkMode(true, true)
            ->sidebarCollapsibleOnDesktop()
            // The top-bar search finds records and menu pages; Ctrl+K (Cmd+K on a Mac) jumps to it.
            ->globalSearch(MailGuardSearch::class)
            ->globalSearchKeyBindings(['ctrl+k', 'command+k'])
            ->databaseNotifications(false)
            ->navigationGroups([
                NavigationGroup::make('Monitor'),
                NavigationGroup::make('Threats'),
                NavigationGroup::make('Accounts'),
                NavigationGroup::make('System'),
            ])
            // The live map on its own page, filling the screen.
            ->navigationItems([
                NavigationItem::make('Live map')->url('/live')->icon('heroicon-o-globe-europe-africa')->group('Monitor')->sort(1)->visible(fn () => ! Edition::lite())
                    ->isActiveWhen(fn () => request()->is('live')),
            ])
            // The menu starts collapsed to icons on a computer (and always closed on a phone); it opens while the mouse rests on it.
            ->renderHook(PanelsRenderHook::HEAD_START, fn () => new HtmlString('<script>try { if (localStorage.getItem("isOpen") === null || window.innerWidth < 1024) { localStorage.setItem("isOpen", "false"); } } catch (e) {}</script>'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.theme'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.app-head'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.app-buttons'))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => view('filament.status-chip'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.sidebar-footer'))
            ->renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER, fn () => view('filament.user-menu-role'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.mail-origins-map-script'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.sidebar-hover'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RequireTwoFactor::class,
            ]);
    }
}
