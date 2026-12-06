<?php

namespace Tests\Unit;

use App\Rules\Cnpj;
use PHPUnit\Framework\TestCase;

class CnpjRuleTest extends TestCase
{
    private function errorFor(string $cnpj): ?string
    {
        $error = null;
        (new Cnpj())->validate('cnpj', $cnpj, function (string $message) use (&$error) {
            $error = $message;
        });

        return $error;
    }

    public function test_valid_cnpj_is_accepted(): void
    {
        $this->assertNull($this->errorFor('11.222.333/0001-81'));
    }

    public function test_cnpj_with_wrong_check_digit_is_rejected(): void
    {
        $this->assertSame('CNPJ inválido. Confira os números.', $this->errorFor('11.222.333/0001-80'));
    }

    public function test_cnpj_with_repeated_digits_is_rejected(): void
    {
        $this->assertSame('CNPJ inválido. Confira os números.', $this->errorFor('00.000.000/0000-00'));
    }
}
