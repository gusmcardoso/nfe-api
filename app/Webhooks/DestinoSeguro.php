<?php

declare(strict_types=1);

namespace App\Webhooks;

use Closure;

/**
 * Proteção contra SSRF: sem isto, um endereço de webhook poderia fazer o servidor chamar
 * a rede interna, como o banco, o Redis ou o serviço de credenciais da AWS (169.254.169.254).
 */
class DestinoSeguro
{
    /** @param (Closure(string): list<string>)|null $resolver troca a consulta ao DNS nos testes */
    public function __construct(
        private readonly bool $permitirRedeInterna = false,
        private readonly ?Closure $resolver = null,
    ) {}

    /**
     * Confere o endereço e devolve o IP que deve ser usado na conexão. Usar este IP, sem consultar
     * o DNS de novo, impede que o nome mude para um endereço interno entre a conferência e o envio.
     *
     * @return array{host: string, porta: int, ip: string}
     *
     * @throws DestinoProibido
     */
    public function conferir(string $url): array
    {
        $partes = parse_url($url);
        $esquema = $partes['scheme'] ?? '';
        $host = trim($partes['host'] ?? '', '[]'); // IPv6 vem entre colchetes

        if ($host === '' || isset($partes['user']) || ! in_array($esquema, $this->permitirRedeInterna ? ['https', 'http'] : ['https'], true)) {
            throw new DestinoProibido('O endereço do webhook deve ser https e não pode ter usuário e senha.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolver($host);

        if ($ips === []) {
            throw new DestinoProibido('O endereço do webhook não foi encontrado no DNS.');
        }

        foreach ($ips as $ip) {
            // Todos os IPs precisam ser públicos, e não só o primeiro.
            if (! $this->permitirRedeInterna && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                throw new DestinoProibido('O endereço do webhook aponta para uma rede interna ou reservada.');
            }
        }

        return ['host' => $host, 'porta' => $partes['port'] ?? ($esquema === 'https' ? 443 : 80), 'ip' => $ips[0]];
    }

    /** @return list<string> */
    private function resolver(string $host): array
    {
        return $this->resolver !== null ? ($this->resolver)($host) : (gethostbynamel($host) ?: []);
    }
}
