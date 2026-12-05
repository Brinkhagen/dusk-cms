<?php

declare(strict_types=1);

namespace Dusk\Identity\Domain;

use InvalidArgumentException;
use SensitiveParameter;

final class AccountInput
{
    public static function validate(
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] string $password,
    ): void {
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A valid account email is required.');
        }
        self::validatePassword($password);
    }

    public static function validatePassword(#[SensitiveParameter] string $password): void
    {
        if (
            strlen($password) > 1024 || !mb_check_encoding($password, 'UTF-8')
            || mb_strlen($password, 'UTF-8') < 12 || str_contains($password, "\0")
        ) {
            throw new InvalidArgumentException('The account password must have at least 12 UTF-8 characters.');
        }
    }
}
