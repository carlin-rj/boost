<?php

declare(strict_types=1);

namespace Laravel\Boost\Support;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;

class BladeRenderer
{
    /**
     * Render a Blade template string with compatibility for Laravel 8+.
     *
     * @param  array<string, mixed>  $data
     */
    public static function render(string $template, array $data = []): string
    {
        $blade = Blade::getFacadeRoot();

        if ($blade !== null && method_exists($blade, 'render')) {
            return Blade::render($template, $data);
        }

        $compiled = Blade::compileString($template);
        $tempBase = tempnam(sys_get_temp_dir(), 'boost_blade_');

        if ($tempBase === false) {
            throw new \RuntimeException('Unable to create temporary file for Blade rendering.');
        }

        $tempPhp = $tempBase.'.php';
        @unlink($tempBase);
        file_put_contents($tempPhp, $compiled);

        try {
            return View::file($tempPhp, $data)->render();
        } finally {
            @unlink($tempPhp);
        }
    }
}
