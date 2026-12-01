<?php

declare(strict_types=1);

namespace Laravel\Mcp\Support;

use BackedEnum;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Stringable;
use Illuminate\Support\Str;
use stdClass;

trait InteractsWithDataCompat
{
    abstract public function all(mixed $keys = null): array;

    abstract protected function data(mixed $key = null, mixed $default = null): mixed;

    public function exists(string|array $key): bool
    {
        return $this->has($key);
    }

    public function has(string|array $key): bool
    {
        $keys = is_array($key) ? $key : func_get_args();

        $input = $this->all();

        foreach ($keys as $value) {
            if (! Arr::has($input, $value)) {
                return false;
            }
        }

        return true;
    }

    public function hasAny(string|array $keys): bool
    {
        $keys = is_array($keys) ? $keys : func_get_args();

        $input = $this->all();

        return Arr::hasAny($input, $keys);
    }

    public function whenHas(string $key, callable $callback, ?callable $default = null): mixed
    {
        if ($this->has($key)) {
            return $callback($this->data($key));
        }

        if ($default) {
            return $default();
        }

        return $this;
    }

    public function filled(string|array $key): bool
    {
        $keys = is_array($key) ? $key : func_get_args();

        foreach ($keys as $value) {
            if ($this->isEmptyString($value)) {
                return false;
            }
        }

        return true;
    }

    public function isNotFilled(string|array $key): bool
    {
        $keys = is_array($key) ? $key : func_get_args();

        foreach ($keys as $value) {
            if (! $this->isEmptyString($value)) {
                return false;
            }
        }

        return true;
    }

    public function anyFilled(string|array $keys): bool
    {
        $keys = is_array($keys) ? $keys : func_get_args();

        foreach ($keys as $key) {
            if ($this->filled($key)) {
                return true;
            }
        }

        return false;
    }

    public function whenFilled(string $key, callable $callback, ?callable $default = null): mixed
    {
        if ($this->filled($key)) {
            return $callback($this->data($key));
        }

        if ($default) {
            return $default();
        }

        return $this;
    }

    public function missing(string|array $key): bool
    {
        $keys = is_array($key) ? $key : func_get_args();

        return ! $this->hasAny($keys);
    }

    public function whenMissing(string $key, callable $callback, ?callable $default = null): mixed
    {
        if ($this->missing($key)) {
            return $callback();
        }

        if ($default) {
            return $default($this->data($key));
        }

        return $this;
    }

    protected function isEmptyString(string $key): bool
    {
        $value = $this->data($key);

        return ! is_bool($value) && ! is_array($value) && trim((string) $value) === '';
    }

    public function str(string $key, mixed $default = null): Stringable
    {
        return $this->string($key, $default);
    }

    public function string(string $key, mixed $default = null): Stringable
    {
        return Str::of((string) $this->data($key, $default));
    }

    public function boolean(?string $key = null, bool $default = false): bool
    {
        return filter_var($this->data($key, $default), FILTER_VALIDATE_BOOLEAN);
    }

    public function integer(string $key, int $default = 0): int
    {
        return (int) $this->data($key, $default);
    }

    public function float(string $key, float $default = 0.0): float
    {
        return (float) $this->data($key, $default);
    }

    public function array(string|array|null $key = null): array
    {
        $value = is_array($key) ? $this->only($key) : $this->data($key);

        return is_array($value) ? $value : (is_null($value) ? [] : [$value]);
    }

    /**
     * @template TEnum of BackedEnum
     *
     * @param  class-string<TEnum>  $enumClass
     * @param  TEnum|null  $default
     * @return TEnum|null
     */
    public function enum(string $key, string $enumClass, mixed $default = null): mixed
    {
        if ($this->isNotFilled($key)) {
            return $default instanceof Closure ? $default() : $default;
        }

        $value = $this->data($key);

        if ($value instanceof $enumClass) {
            return $value;
        }

        return $enumClass::tryFrom($value) ?? ($default instanceof Closure ? $default() : $default);
    }

    public function collect(string|array|null $key = null): Collection
    {
        return new Collection(
            is_array($key) ? $this->only($key) : $this->data($key)
        );
    }

    public function only(mixed $keys): array
    {
        $results = [];

        $input = $this->all();

        $placeholder = new stdClass;

        foreach (is_array($keys) ? $keys : func_get_args() as $key) {
            $value = data_get($input, $key, $placeholder);

            if ($value !== $placeholder) {
                Arr::set($results, $key, $value);
            }
        }

        return $results;
    }

    public function except(mixed $keys): array
    {
        $keys = is_array($keys) ? $keys : func_get_args();

        $results = $this->all();

        Arr::forget($results, $keys);

        return $results;
    }
}
