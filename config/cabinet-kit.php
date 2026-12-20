<?php

return [

    // Host project's user model/table.
    'user_model' => \App\Models\User::class,
    'users_table' => 'users',
    // Column on the users table used by HasSettings for per-user preferences
    // (current_account, menu_groups, onboarding flags). Point this at an
    // existing jsonb column instead of running the bundled migration if the
    // host project already has one.
    'user_settings_column' => 'settings',

    // Account model the package queries and creates accounts through. A host
    // that had its own `accounts` table before the package points this at its
    // own model; the profile helpers of the bundled account screens (info,
    // fillProfile) then have to come from that model as well.
    'account_model' => \Posio\CabinetKit\Models\Account::class,

    // Route prefix + name prefix for every CabinetKit route (routes/cabinet.php).
    // The bundled auth routes (login/register/logout/password reset/email
    // verification) live under the same URL prefix but keep Laravel's own
    // unprefixed route names (login, register, ...) so framework internals
    // (auth middleware redirects, signed verification links) resolve them.
    'route_prefix' => 'cabinet',
    'route_name_prefix' => 'cabinet-kit.',

    // Middleware stack applied to the authenticated CabinetKit route group,
    // in order. 'auth' must resolve against the host's own guard.
    'middleware' => ['web', 'auth'],

    // Landing pages of the auth flow moved to config/cabinet-kit-redirects.php.

    // Blade root view every CabinetKit Inertia page renders into. The bundled
    // view (resources/views/app.blade.php in the package) prints @routes,
    // @vite(vite_entry) and @inertia. Point this at your own view to take
    // full control of the cabinet's HTML shell.
    'root_view' => 'cabinet-kit::app',

    // Register bundled auth routes (login/register/password/email verify).
    // Set to false when the host application already owns these route names.
    'auth_routes' => true,

    // Adopting the package in a project that already runs a cabinet of its own
    // (its own schema, roles, routes, error pages and console commands). Each
    // switch turns off one thing the package otherwise does to the whole
    // application; left on, a fresh install behaves as before.
    'host_integration' => [
        // Bundled migrations: tables, system users and menu rows.
        'load_migrations' => true,
        // routes/cabinet.php, including the auth routes.
        'load_routes' => true,
        // Roles and permissions reconciled with the package after every migrate.
        'sync_roles' => true,
        // 403 → profile page, broken verification link → sign-in page.
        'exception_redirects' => true,
        // Inertia props `registration_open` and `social_auth`.
        'share_auth_props' => true,
        // Package lang/*.json as a fallback layer under the host's own keys.
        'json_translations' => true,
        // sitemap:generate and site:import-brand. Off when the host registers
        // commands under the same names: the later registration would win.
        'site_commands' => true,
        // Block list of `blocked_ips` in front of every route of the application.
        'block_ips' => true,
    ],

    // Адреса, которым закрыт весь сервис (сайт, кабинет, API, касса): через запятую,
    // отдельный адрес или подсеть - 1.2.3.4, 5.6.7.0/24, 2001:db8::/32. Сверка идёт в
    // памяти, без базы и кэша, поэтому на скорость ответа не влияет. Правка .env
    // действует сразу, если конфиг не собран в кэш (иначе - после config:cache).
    'blocked_ips' => env('BLOCKED_IPS', ''),

    // Частота гостевых действий с одного IP; 0 снимает ограничение.
    //   registration   - не больше max_per_ip заведённых учёток за окно decay_minutes
    //                    (окно от первой регистрации): форма и первый вход через Google/Apple;
    //   password_reset - отправленное письмо сброса пароля не чаще раза в interval_minutes.
    'ip_limits' => [
        'registration' => [
            'max_per_ip' => (int) env('CABINET_REGISTRATION_MAX_PER_IP', 2),
            'decay_minutes' => (int) env('CABINET_REGISTRATION_DECAY_MINUTES', 60),
        ],
        'password_reset' => [
            'interval_minutes' => (int) env('CABINET_PASSWORD_RESET_INTERVAL_MINUTES', 5),
        ],
    ],

    // Проверка «не робот» в формах регистрации и сброса пароля - Cloudflare Turnstile. Включается сама,
    // когда заданы оба ключа виджета (панель Cloudflare → Turnstile → Add widget);
    // сайт для этого через Cloudflare проксировать не нужно. Для разработки -
    // тестовые ключи Cloudflare, проходящие всегда. log_channel - канал журнала сбоев
    // связи с Cloudflare (пусто - канал по умолчанию).
    'captcha' => [
        'enabled' => (bool) env('CABINET_CAPTCHA_ENABLED', true),
        'site_key' => env('TURNSTILE_SITE_KEY', ''),
        'secret_key' => env('TURNSTILE_SECRET_KEY', ''),
        'log_channel' => null,
    ],

    // How the bundled cabinet shell (side menu, burger menu, permission
    // matrix) reaches routes. A host that keeps its own names for these
    // screens maps the package's route names onto its own; its logout route
    // may also answer GET, while the bundled one accepts POST only. Shared
    // to the frontend as the `cabinet_kit_frontend` prop only when changed.
    'frontend' => [
        'routes' => [
            // 'cabinet-kit.settings' => 'cabinet.settings',
        ],
        'logout_method' => 'post',
        // "Sign in as …" after an email confirmation opened under another
        // user: the bundled route accepts POST only.
        'switch_account_method' => 'post',
        // Route name of the public home page; the logo of the auth pages links
        // to it through the localized route helper. null — the logo is no link.
        'home_route' => null,
        // Logo of the auth pages when the site settings have none.
        'auth_logo' => '/brand-assets/logo_dark_theme.svg',
        // Mobile bottom tab bar: account configuration code → role → route
        // names (`default` on both levels is the fallback). null — the
        // package's own set.
        'tab_bar_sets' => null,
    ],

    // Самостоятельная регистрация (форма регистрации и первый вход через Google/Apple):
    //   closed   — закрыта: кабинет — админка обслуживания сайта, пользователей заводит
    //              администратор; вход уже заведённых не затрагивается;
    //   approval — открыта, но в кабинет новичок попадает после одобрения администратором
    //              с правом sysper-users (адресаты письма — cabinet_onboarding);
    //   open     — открыта без одобрения.
    'registration' => env('CABINET_REGISTRATION', 'closed'),

    // Как отвечать на регистрацию и вход через провайдеров при закрытой регистрации:
    // false - 404 (регистрации здесь нет вовсе); true - переход на экран входа с
    // сообщением, что регистрация временно недоступна из-за обслуживания.
    'registration_closed_redirect' => (bool) env('CABINET_REGISTRATION_CLOSED_REDIRECT', false),

    // Новые входы в кабинет (форма, Google/Apple, регистрация):
    //   open   - открыты;
    //   closed - закрыты для всех, кроме администраторов платформы (супер-администратор
    //            и держатели системного права login_closed_bypass_permission); уже открытые
    //            сессии не прерываются. Закрытый вход закрывает и регистрацию.
    'login_access' => env('CABINET_LOGIN', 'open'),
    'login_closed_bypass_permission' => 'sysper-users',

    // Одобрение регистрации: классы писем администратору и новичку (хост со своими
    // шаблонами подставляет свои, конструктор тот же) и канал журнала для сбоев
    // рассылки (пусто — канал по умолчанию).
    'registration_approval' => [
        'notifications' => [
            'request' => \Posio\CabinetKit\Notifications\RegistrationApprovalRequest::class,
            'approved' => \Posio\CabinetKit\Notifications\RegistrationApproved::class,
        ],
        'log_channel' => null,
        // Отказ запросу данных, пока регистрацию не одобрили, несёт адрес входа
        // (поле redirect) — для клиента API, который по нему уводит на вход.
        'json_redirect' => false,
    ],

    // Защита входа от подбора пароля: max_attempts неудач за окно window_minutes ставят
    // вход на паузу. Паузы (минуты) растут с каждой серией подряд: первая, вторая, третья
    // и дальше последняя. Рост сбрасывается после escalation_reset_minutes без новых пауз.
    // Счётчики: email_ip - почта с одного адреса, ip - адрес по всем почтам (перебор списка
    // учёток), email - почта со всех адресов (распределённый подбор); паузой по почте не
    // закрываются адреса, с которых в учётку входили за known_ip_days.
    // max_attempts = 0 отключает счётчик.
    'login' => [
        'scopes' => [
            'email_ip' => ['max_attempts' => 5, 'window_minutes' => 15, 'pauses' => [1, 5, 15]],
            'ip' => ['max_attempts' => 20, 'window_minutes' => 5, 'pauses' => [5, 15, 30]],
            'email' => ['max_attempts' => 15, 'window_minutes' => 15, 'pauses' => [15, 30, 60]],
        ],
        'escalation_reset_minutes' => 60,
        'known_ip_days' => 90,
    ],

    // Сброс пароля. report_unknown_email — неизвестная почта подсвечивается ошибкой
    // поля (по умолчанию ответ одинаков для любой почты, чтобы по форме нельзя было
    // выяснить, кто зарегистрирован); check_token_before_form — протухшая ссылка
    // объясняется сразу, а не после заполнения формы.
    'password_reset' => [
        'report_unknown_email' => false,
        'check_token_before_form' => false,
    ],

    // Выход. full_reload — после выхода страница загружается заново целиком (адрес из
    // after_logout может вести в другое приложение хоста), а не переходом внутри кабинета.
    'logout' => [
        'full_reload' => false,
    ],

    // Social sign-in through Laravel Socialite (requires laravel/socialite, plus
    // socialiteproviders/apple for Apple). Set a provider's `enabled` flag to
    // false to hide its form controls and make its endpoints answer 404. The
    // credentials are bridged into
    // config('services.*') at boot unless the host already defines them there,
    // so a consumer only has to fill in the env vars. A provider left without a
    // client id answers 404: its routes stay registered either way so the
    // sign-in page keeps resolving their URLs. Leave `redirect` empty to use
    // the bundled callback route under `route_prefix`.
    'social_auth' => [
        'google' => [
            'enabled' => env('GOOGLE_AUTH_ENABLED', true),
            'client_id' => env('GOOGLE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CLIENT_SECRET'),
            'redirect' => env('GOOGLE_REDIRECT_URI'),
        ],
        'apple' => [
            'enabled' => env('APPLE_AUTH_ENABLED', true),
            'client_id' => env('APPLE_CLIENT_ID'),
            // Apple has no static secret: the driver signs a short-lived one
            // from the key/team identifiers and the private key below.
            'client_secret' => '',
            'key_id' => env('APPLE_KEY_ID'),
            'team_id' => env('APPLE_TEAM_ID'),
            'private_key' => env('APPLE_PRIVATE_KEY'),
            'redirect' => env('APPLE_REDIRECT_URI'),
        ],
    ],

    // Vite entry the bundled root view loads. Must also be listed in the
    // host vite.config.js `input` array. cabinet-kit:install scaffolds it.
    'vite_entry' => 'resources/_admin/js/cabinet.ts',

    // Host override components. Paths are relative to resource_path().
    'overrides_path' => '_admin/overrides',

    // JSON translations exposed to Vue as $t(). By default CabinetKit reads
    // the host's Laravel JSON file: lang/{locale}.json.
    'translations' => [
        'json_paths' => [lang_path()],
        'fallback_locale' => null,
        'locales' => [
            'uk' => [
                'name' => 'Ukrainian',
                'icon' => 'emojione:flag-for-ukraine',
            ],
            'en' => [
                'name' => 'English',
                'icon' => 'emojione:flag-for-united-kingdom',
            ],
        ],
    ],

    // Группы переводов пакета (auth, passwords, validation, pagination, emails,
    // mail) — переводами самого приложения, под файлами lang/ хоста: хост, у которого
    // они совпадают с пакетными, может не держать своих копий. JSON-словари того же
    // назначения включает host_integration.json_translations.
    'app_translations' => false,

    // Email confirmation and password reset letters, built from the package's
    // templates in the visitor's language instead of Laravel's stock English
    // ones. Customize from the host, nothing in vendor:
    // - texts: lang/vendor/cabinet-kit/{locale}/mail.php — only the keys you
    //   list there are replaced;
    // - templates: resources/views/vendor/cabinet-kit/mail/{verify-email,
    //   reset-password,layout}.blade.php are picked up automatically, or point
    //   `views` at any view of your own.
    // `php artisan vendor:publish --tag=cabinet-kit-mail` copies both as a start.
    // Set `enabled` to false to keep Laravel's letters or your own
    // VerifyEmail/ResetPassword::toMailUsing callbacks (those always win).
    'auth_mail' => [
        'enabled' => true,
        'views' => [
            'verify_email' => 'cabinet-kit::mail.verify-email',
            'reset_password' => 'cabinet-kit::mail.reset-password',
        ],
    ],

    // Built-in users created during installation. Existing users are kept as-is:
    // passwords are only written when the user row is first created.
    //
    // Their passwords are listed here, and are therefore the same in every
    // project built on this package: an account still holding the one written
    // below is led to the password form and nowhere else until it picks its
    // own. Turn that off only when those passwords are managed outside the
    // application.
    'force_system_password_change' => true,
    'system_team_id' => 0,
    // Системная роль, выдаваемая новому пользователю сразу после подтверждения
    // почты (соц-вход подтверждает её сразу). Пусто — роль не выдаётся.
    'default_system_role' => 'System user',
    'system_users' => [
        'sa' => [
            'name' => 'sa',
            'email' => env('CABINET_KIT_SA_EMAIL', 'sa@gmail.com'),
            'password' => env('CABINET_KIT_SA_PASSWORD', '12345678'),
            'system_role' => 'SAdmin',
            'account_name' => 'Root Account',
        ],
        'admin' => [
            'name' => 'admin',
            'email' => env('CABINET_KIT_ADMIN_EMAIL', 'admin@gmail.com'),
            'password' => env('CABINET_KIT_ADMIN_PASSWORD', '12345678'),
            'system_role' => 'System administrator',
            'account_name' => 'Admin Account',
        ],
    ],

    // Per-account roles (Spatie Permission teams, team_id = account_id).
    // Every role named here is created on php artisan migrate, together with
    // the system roles, if it does not exist yet.
    'roles' => [
        'owner_role' => 'Account owner',
        'default_member_role' => 'Administrator',
        'assignable_roles' => ['Administrator', 'Manager', 'User'],
    ],

    // Страница «Users» и её API.
    //   list             — класс-вызываемое `(Request) => iterable`, отдающее строки
    //                      списка вместо запроса пакета (хост со своими полями строки);
    //   permission_flags — дополнительные признаки прав страницы: флаг => системное право
    //                      (вкладки карточки пользователя хоста);
    //   root_immutable   — встроенного суперадминистратора не правит никто, в том числе он сам.
    'users_admin' => [
        'list' => null,
        'permission_flags' => [],
        'root_immutable' => false,
    ],

    // Where the bundled log viewer (opcodesio/log-viewer) is mounted. CabinetKit
    // writes this into the viewer's own runtime config, which is never published
    // — unless you publish config/log-viewer.php, and then that file wins and
    // this key is ignored. Access is gated by the `sysper-log-view` system
    // permission. Keep the Logs menu item below pointing at the same path.
    'log_viewer' => [
        'route_path' => 'admin/log-viewer',
    ],

    // Brand and appearance an operator edits from the cabinet ("Site settings" /
    // "Cabinet settings"): site name, favicon, default theme, logos.
    //
    // `views` lists the host Blade views that receive $site_name, $site_favicon
    // and $site_theme through a view composer. The cabinet's own root view is
    // always covered; add the public site's layout view name here (e.g. 'main')
    // and print those variables in it — see docs/cabinet-kit/site-settings.md.
    //
    // The favicon/theme keys a view gets are chosen by `scopes`: the cabinet
    // scope for cabinet views, the main scope for everything else. A view mapped
    // to `null` gets the site name only — that is how an app whose own icon and
    // theme are part of the product itself opts out.
    'site' => [
        'views' => [
            'cabinet-kit::app' => 'cabinet',
        ],
        // Share the `site` Inertia prop (name + logos) on every Inertia response,
        // not only cabinet pages — the public site's header reads it too.
        'share_prop' => true,
    ],

    // Per-page SEO meta, Open Graph and JSON-LD for the host's public pages.
    // Content lives in the `seo_meta` table, edited in the cabinet's SEO section;
    // site-wide values (organization, navigation) live in config/seo.php.
    'seo' => [
        // Share the `seo` Inertia prop consumed by SeoMeta.vue. Turn off on a
        // project with no public site: nothing reads the prop there.
        'share_prop' => true,
        // Route name prefilled during installation, and the one JSON-LD treats
        // as the site's front page.
        'home_route' => 'home',
        // Class with a generate(array): array method behind the "Generate with
        // AI" button of the SEO card. Without it the button answers "not
        // configured" — the package ships no language model of its own.
        'meta_generator' => null,
    ],

    // Side menu groups. Each item needs either a `route` name (Inertia visit)
    // or a `link` (plain href). `permission` gates visibility (null = always shown).
    'menu' => [
        [
            'label' => 'Administration',
            'children' => [
                ['id' => 'users', 'label' => 'Користувачі', 'icon' => 'ph:users', 'route' => 'cabinet-kit.users', 'permission' => 'sysper-users'],
                ['id' => 'permissions', 'label' => 'Дозволи', 'icon' => 'fluent-mdl2:permissions', 'route' => 'cabinet-kit.permissions', 'permission' => 'sysper-roles'],
                ['id' => 'permissions-account', 'label' => 'Ролі акаунту', 'icon' => 'fluent-mdl2:permissions', 'route' => 'cabinet-kit.permissions.account', 'permission' => 'sysper-roles'],
                // Plain href on purpose: the log viewer is not an Inertia page,
                // and an Inertia visit would render it inside the modal frame
                // instead of navigating there. Path mirrors `log_viewer` above.
                ['id' => 'logs', 'label' => 'Logs', 'icon' => 'ix:log', 'link' => '/admin/log-viewer', 'permission' => 'sysper-log-view'],
            ],
        ],
    ],

];
