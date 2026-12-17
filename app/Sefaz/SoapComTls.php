<?php

declare(strict_types=1);

namespace App\Sefaz;

use App\Nfe\Homologacao;
use NFePHP\Common\Certificate;
use NFePHP\Common\Soap\SoapBase;
use NFePHP\Common\Soap\SoapInterface;

/**
 * Envio por cURL que confere o certificado do servidor.
 *
 * A classe SoapCurl da biblioteca desliga essa conferência, porque os servidores da SEFAZ usam a
 * ICP-Brasil, que o Linux não conhece. Aqui a raiz da ICP-Brasil vem junto com o projeto, então dá
 * para conferir. Sem isso, alguém no meio do caminho poderia responder no lugar da SEFAZ.
 */
class SoapComTls extends SoapBase implements SoapInterface
{
    private const SEGUNDOS_PARA_CONECTAR = 10;

    private const SEGUNDOS_NO_TOTAL = 30; // menor que os 60 do worker

    public function __construct(Certificate $certificado, private readonly string $raizConfiavel)
    {
        parent::__construct($certificado);
        $this->setEncriptPrivateKey(true); // a chave vai para o arquivo temporário cifrada
    }

    /**
     * @param  string  $url
     * @param  string  $operation
     * @param  string  $action
     * @param  int  $soapver
     * @param  array<string, mixed>  $parameters
     * @param  array<string, string>  $namespaces
     * @param  string  $request
     * @param  mixed  $soapheader
     */
    public function send($url, $operation = '', $action = '', $soapver = SOAP_1_2, $parameters = [], $namespaces = [], $request = '', $soapheader = null): string
    {
        Homologacao::exigirNoEndereco($url);
        $this->saveTemporarilyKeyFiles();

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_CONNECTTIMEOUT => self::SEGUNDOS_PARA_CONECTAR,
            CURLOPT_TIMEOUT => self::SEGUNDOS_NO_TOTAL,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CAINFO => $this->raizConfiavel,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            CURLOPT_SSLCERT => $this->tempdir.$this->certfile,
            CURLOPT_SSLKEY => $this->tempdir.$this->prifile,
            CURLOPT_KEYPASSWD => $this->temppass,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $this->makeEnvelopeSoap($request, $namespaces, $soapver, $soapheader),
            CURLOPT_HTTPHEADER => ["Content-Type: application/soap+xml;charset=utf-8;action={$action}"],
        ]);

        $corpo = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if (! is_string($corpo)) {
            throw new SefazSemResposta('Falha de comunicação com a SEFAZ: '.curl_error($curl));
        }

        if ($status !== 200) {
            throw new SefazSemResposta("A SEFAZ respondeu HTTP {$status}.");
        }

        return $corpo;
    }
}
