<?php

namespace Tests\Unit;

use App\Support\BooleanInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BooleanInputTest extends TestCase
{
    #[DataProvider('safeTrueProvider')]
    public function test_normalizes_safe_true_representations(mixed $value): void
    {
        $this->assertTrue(BooleanInput::normalize($value));
    }

    #[DataProvider('safeFalseProvider')]
    public function test_normalizes_safe_false_representations(mixed $value): void
    {
        $this->assertFalse(BooleanInput::normalize($value));
    }

    #[DataProvider('rejectedProvider')]
    public function test_leaves_invalid_values_for_boolean_rule(mixed $value): void
    {
        $this->assertSame($value, BooleanInput::normalize($value));
    }

    public function test_string_false_is_not_truthy(): void
    {
        $this->assertFalse(BooleanInput::normalize('false'));
        $this->assertNotSame(true, BooleanInput::normalize('false'));
    }

    public static function safeTrueProvider(): array
    {
        return [
            [true],
            [1],
            [1.0],
            ['1'],
            ['true'],
            ['TRUE'],
            [' True '],
        ];
    }

    public static function safeFalseProvider(): array
    {
        return [
            [false],
            [0],
            [0.0],
            ['0'],
            ['false'],
            ['FALSE'],
            [' False '],
        ];
    }

    public static function rejectedProvider(): array
    {
        return [
            ['on'],
            ['yes'],
            ['no'],
            ['2'],
            ['falsey'],
            [2],
            [null],
            [[]],
        ];
    }
}
