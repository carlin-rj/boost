## Laravel 8

- Middleware typically live in `app/Http/Middleware/` and service providers in `app/Providers/`.
- Laravel 8 has a `bootstrap/app.php` file that creates the application instance and binds kernel contracts, but does not use it for application configuration like Laravel 11:
    - Middleware registration is in `app/Http/Kernel.php`
    - Exception handling is in `app/Exceptions/Handler.php`
    - Console commands and schedule registration is in `app/Console/Kernel.php`
    - Rate limits likely exist in `RouteServiceProvider` or `app/Http/Kernel.php`
- When using Eloquent model casts, you must use `protected $casts = [];` and not the `casts()` method. The `casts()` method isn't available on models in Laravel 8.
- Eloquent accessors and mutators in Laravel 8 use traditional `get{Attribute}Attribute` and `set{Attribute}Attribute` methods (`Illuminate\Database\Eloquent\Casts\Attribute` was introduced in Laravel 9).
- Laravel 8 helpers/facades differences:
    - `str()` global helper, `fake()` helper, `Blade::render()`, `Process` facade, and `Vite` facade are NOT available in Laravel 8 — use `Str::of()`, `$this->faker`, Laravel Mix (`mix()`), or Symfony `Process` instead.
    - Controller route groups (`Route::controller(...)`) and `->whereAlphaNumeric()` / `to_route()` are NOT available in Laravel 8.
    - Database migrations typically return named classes (e.g., `class CreateExampleTable extends Migration`), though anonymous migrations arrived in Laravel 8.37+.
