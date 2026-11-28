<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

use KaririCode\Logging\Attribute\SensitiveField;

/** An object with public, sensitive, private, static and uninitialized properties, for the normalizer. */
final class Customer
{
    public static string $registry = 'static values are not written';

    public ?self $referrer = null;

    public string $notSetYet;

    public function __construct(
        public string $name,
        #[SensitiveField]
        public string $taxId,
        #[SensitiveField(replacement: '[card]')]
        public string $card,
        private string $password = 'private values are not written',
    ) {}

    public function password(): string
    {
        return $this->password;
    }
}
