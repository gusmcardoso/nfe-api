<?php

declare(strict_types=1);

namespace Entrega\Testes;

use Entrega\Segredo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase as Base;
use RuntimeException;

final class SegredoTest extends Base
{
    private const APP_KEY = 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=';

    /** Gerado pelo Crypt::encryptString('segredo-do-teste') do Laravel, com a chave acima. */
    private const DO_LARAVEL = 'eyJpdiI6Im5GRklzeHM3Qkg5YjJ0YnRYYy90VGc9PSIsInZhbHVlIjoiWC9iSGc2Qy9ySk52ZWhrSk1DOGYreUdISSsvSVNzWTBiZTJZQ3BoOWtOOD0iLCJtYWMiOiI4MTA5ZmVjMjg5MjllMzNjMGI3Y2MzNTYyY2I2MTI0ZWJhMTRhNTNiMTEyOTU4MzBkNDNhMzFmZGViNmM2YjM1IiwidGFnIjoiIn0=';

    #[TestDox('abre o que o Laravel cifrou')]
    public function test_abre(): void
    {
        self::assertSame('segredo-do-teste', (new Segredo(self::APP_KEY))->abrir(self::DO_LARAVEL));
    }

    #[TestDox('recusa um valor alterado')]
    public function test_alterado(): void
    {
        $partes = json_decode((string) base64_decode(self::DO_LARAVEL, true), true);
        $partes['iv'] = base64_encode(random_bytes(16));

        $this->expectExceptionMessage('alterado');
        (new Segredo(self::APP_KEY))->abrir(base64_encode((string) json_encode($partes)));
    }

    #[TestDox('recusa APP_KEY inválida')]
    #[DataProvider('chavesInvalidas')]
    public function test_chave_invalida(string $chave): void
    {
        $this->expectException(RuntimeException::class);
        new Segredo($chave);
    }

    /** @return array<string, array{string}> */
    public static function chavesInvalidas(): array
    {
        return ['vazia' => [''], 'curta' => ['base64:'.base64_encode('curta')], 'não é base64' => ['base64:***']];
    }
}
