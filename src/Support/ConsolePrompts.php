<?php

declare(strict_types=1);

namespace Laravel\Boost\Support;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Terminal;

class ConsolePrompts
{
    public static function hasLaravelPrompts(): bool
    {
        return function_exists('Laravel\\Prompts\\confirm')
            && function_exists('Laravel\\Prompts\\multiselect')
            && function_exists('Laravel\\Prompts\\intro')
            && function_exists('Laravel\\Prompts\\note');
    }

    public static function terminalCols(): int
    {
        if (class_exists(\Laravel\Prompts\Terminal::class)) {
            $terminal = app(\Laravel\Prompts\Terminal::class);
            $terminal->initDimensions();

            return $terminal->cols();
        }

        return max(40, (new Terminal)->getWidth());
    }

    public static function intro(Command $command, string $message): void
    {
        if (self::hasLaravelPrompts()) {
            \Laravel\Prompts\intro($message);

            return;
        }

        $command->newLine();
        $command->line(self::bgCyan(self::black(self::bold(" {$message} "))));
    }

    public static function note(Command $command, string $message): void
    {
        if (self::hasLaravelPrompts()) {
            \Laravel\Prompts\note($message);

            return;
        }

        $command->line($message);
    }

    public static function confirm(
        Command $command,
        InputInterface $input,
        OutputInterface $output,
        string $label,
        bool $default = false,
        string $hint = ''
    ): bool {
        if (! $input->isInteractive()) {
            return $default;
        }

        if (self::hasLaravelPrompts()) {
            return \Laravel\Prompts\confirm(
                label: $label,
                default: $default,
                hint: $hint,
            );
        }

        if ($hint !== '') {
            $command->line("<comment>{$hint}</comment>");
        }

        return (bool) $command->getHelper('question')->ask(
            $input,
            $output,
            new ConfirmationQuestion($label.' ', $default)
        );
    }

    /**
     * @param  array<string, string>|Collection<string, string>  $options
     * @param  array<int, string>|Collection<int, string>  $default
     * @return array<int, string>
     */
    public static function multiselect(
        Command $command,
        InputInterface $input,
        OutputInterface $output,
        string $label,
        array|Collection $options,
        array|Collection $default = [],
        int $scroll = 5,
        bool $required = false,
        string $hint = ''
    ): array {
        $optionsArray = $options instanceof Collection ? $options->all() : $options;
        $defaultArray = $default instanceof Collection ? $default->values()->all() : array_values($default);

        if ($optionsArray === []) {
            return [];
        }

        if (! $input->isInteractive()) {
            if ($defaultArray !== []) {
                return $defaultArray;
            }

            return $required ? [(string) array_key_first($optionsArray)] : [];
        }

        if (self::hasLaravelPrompts()) {
            /** @var array<int, string> $result */
            $result = \Laravel\Prompts\multiselect(
                label: $label,
                options: $optionsArray,
                default: $defaultArray,
                scroll: $scroll,
                required: $required,
                hint: $hint,
            );

            return $result;
        }

        if ($hint !== '') {
            $command->line("<comment>{$hint}</comment>");
        }

        $keys = array_keys($optionsArray);
        $defaultIndexes = [];
        foreach ($defaultArray as $defKey) {
            if (in_array($defKey, $keys, true)) {
                $defaultIndexes[] = (string) $defKey;
            }
        }

        $defaultString = $defaultIndexes !== [] ? implode(',', $defaultIndexes) : null;
        $question = new ChoiceQuestion($label, $optionsArray, $defaultString);
        $question->setMultiselect(true);

        $selected = $command->getHelper('question')->ask(
            $input,
            $output,
            $question
        );

        return is_array($selected) ? array_values($selected) : [$selected];
    }

    public static function green(string $text): string
    {
        return "\e[32m{$text}\e[39m";
    }

    public static function red(string $text): string
    {
        return "\e[31m{$text}\e[39m";
    }

    public static function black(string $text): string
    {
        return "\e[30m{$text}\e[39m";
    }

    public static function bold(string $text): string
    {
        return "\e[1m{$text}\e[22m";
    }

    public static function bgYellow(string $text): string
    {
        return "\e[43m{$text}\e[49m";
    }

    public static function bgCyan(string $text): string
    {
        return "\e[46m{$text}\e[49m";
    }

    public static function reset(string $text): string
    {
        return "\e[0m{$text}";
    }
}
