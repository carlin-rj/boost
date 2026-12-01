## Laravel 9

- Middleware typically live in `app/Http/Middleware/` and service providers in `app/Providers/`.
- Laravel 9 has a `bootstrap/app.php` file that creates the application instance and binds kernel contracts, but does not use it for application configuration like Laravel 11:
    - Middleware registration is in `app/Http/Kernel.php`
    - Exception handling is in `app/Exceptions/Handler.php`
    - Console commands and schedule registration is in `app/Console/Kernel.php`
    - Rate limits likely exist in `RouteServiceProvider` or `app/Http/Kernel.php`
- When using Eloquent model casts, you must use `protected $casts = [];` and not the `casts()` method. The `casts()` method isn't available on models in Laravel 9.
- Eloquent accessors and mutators can use `Illuminate\Database\Eloquent\Casts\Attribute::make()` (introduced in Laravel 9) as well as legacy `get{Attribute}Attribute` / `set{Attribute}Attribute` methods.
- Laravel 9 differences from newer versions:
    - `Illuminate\Support\Facades\Process` is NOT available (introduced in Laravel 10); use Symfony `Process` if running shell commands.
    - Anonymous migrations are the default; `str()`, `to_route()`, `fake()` (9.x), and `Blade::render()` are available depending on minor release, while `Vite` was introduced in Laravel 9.19 (older 9.x apps may use Laravel Mix).
