<?php

declare(strict_types=1);

namespace App\Nfe;

use App\Enums\FormaPagamento;
use App\Models\Nota;
use App\Models\NotaItem;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use DOMDocument;
use LogicException;
use NFePHP\Common\Keys;
use NFePHP\Common\UFList;
use NFePHP\NFe\Make;

/**
 * Monta o XML da NF-e, ainda sem assinatura.
 * Cobre a venda no balcão para cliente identificado: presencial, sem frete e dentro do estado.
 */
class NfeXmlBuilder
{
    public const SCHEMA = 'PL_010i';

    private const CSOSN_SEM_VALOR = ['102', '103', '300', '400', '500'];

    private const CST_SEM_VALOR = ['40', '41', '50', '60'];

    private const PIS_COFINS_COM_ALIQUOTA = ['01', '02'];

    private const PIS_COFINS_SEM_VALOR = ['04', '05', '06', '07', '08', '09'];

    private const PIS_COFINS_OUTRAS = ['49', '99'];

    public function montar(Nota $nota, CarbonImmutable $emissao): string
    {
        $nota->loadMissing(['emitente', 'itens.regra']);
        $make = new Make(self::SCHEMA);

        $make->taginfNFe((object) ['versao' => '4.00', 'Id' => null, 'pk_nItem' => null]);
        $this->identificacao($make, $nota, $emissao);
        $this->emitente($make, $nota);
        $this->destinatario($make, $nota);

        foreach ($nota->itens as $item) {
            $this->item($make, $item);
        }

        $make->tagtransp((object) ['modFrete' => 9]); // 9 = sem transporte
        $this->pagamentos($make, $nota);
        $this->responsavelTecnico($make);

        $xml = $make->render();

        if ($make->getErrors() !== [] || $xml === '') {
            throw new NotaInvalida('XML não montado: '.implode(' | ', $make->getErrors()));
        }

        Homologacao::exigirNoXml($xml);
        $this->conferirTotal($xml, $nota);

        return $xml;
    }

    private function identificacao(Make $make, Nota $nota, CarbonImmutable $emissao): void
    {
        $make->tagide((object) [
            'cUF' => UFList::getCodeByUF($nota->emitente->uf),
            'cNF' => Keys::random((string) $nota->numero), // parte aleatória da chave de acesso
            'natOp' => 'VENDA DE MERCADORIA',
            'mod' => $nota->modelo,
            'serie' => $nota->serie,
            'nNF' => $nota->numero,
            'dhEmi' => $emissao->setTimezone(config()->string('nfe.fuso'))->format('Y-m-d\TH:i:sP'),
            'tpNF' => 1, // saída
            'idDest' => 1, // entregue no balcão: operação interna, mesmo que o cliente seja de fora
            'cMunFG' => $nota->emitente->codigo_municipio,
            'tpImp' => 1,
            'tpEmis' => 1, // sem contingência
            'cDV' => 0, // a biblioteca calcula
            'tpAmb' => Homologacao::TP_AMB,
            'finNFe' => 1,
            'indFinal' => $this->inscricao($nota) === null ? 1 : 0,
            'indPres' => 1, // presencial
            'procEmi' => 0,
            'verProc' => 'nfe-api',
        ]);
    }

    private function emitente(Make $make, Nota $nota): void
    {
        $emitente = $nota->emitente;

        $make->tagEmit((object) [
            'xNome' => $emitente->razao_social,
            'xFant' => $emitente->nome_fantasia,
            'IE' => $emitente->inscricao_estadual,
            'CRT' => $emitente->crt->value,
            'CNPJ' => $emitente->cnpj,
        ]);

        $make->tagenderEmit((object) [
            'xLgr' => $emitente->logradouro,
            'nro' => $emitente->numero,
            'xCpl' => $emitente->complemento,
            'xBairro' => $emitente->bairro,
            'cMun' => $emitente->codigo_municipio,
            'xMun' => $emitente->municipio,
            'UF' => $emitente->uf,
            'CEP' => $emitente->cep,
            'cPais' => '1058',
            'xPais' => 'BRASIL',
            'fone' => $emitente->telefone,
        ]);
    }

    private function destinatario(Make $make, Nota $nota): void
    {
        $destinatario = $nota->destinatario;
        $endereco = $destinatario['endereco'];
        $inscricao = $this->inscricao($nota);

        $make->tagdest((object) [
            'xNome' => Homologacao::DESTINATARIO,
            'indIEDest' => $inscricao === null ? 9 : 1, // 9 = não contribuinte
            'IE' => $inscricao,
            'email' => $destinatario['email'] ?? null,
            strlen($destinatario['documento']) === 11 ? 'CPF' : 'CNPJ' => $destinatario['documento'],
        ]);

        $make->tagenderDest((object) [
            'xLgr' => $endereco['logradouro'],
            'nro' => $endereco['numero'],
            'xCpl' => $endereco['complemento'] ?? null,
            'xBairro' => $endereco['bairro'],
            'cMun' => $endereco['codigo_municipio'],
            'xMun' => $endereco['municipio'],
            'UF' => $endereco['uf'],
            'CEP' => $endereco['cep'],
            'cPais' => '1058',
            'xPais' => 'BRASIL',
        ]);
    }

    private function item(Make $make, NotaItem $item): void
    {
        $n = $item->ordem;
        $preco = Dinheiro::paraXml($item->preco_centavos);

        $make->tagprod((object) [
            'item' => $n,
            'cProd' => $item->codigo,
            'cEAN' => 'SEM GTIN',
            'xProd' => $item->descricao,
            'NCM' => $item->ncm,
            'CFOP' => $item->regra->cfop_interno,
            'uCom' => $item->unidade,
            'qCom' => $item->quantidade,
            'vUnCom' => $preco,
            'vProd' => Dinheiro::paraXml($item->total_centavos),
            'cEANTrib' => 'SEM GTIN',
            'uTrib' => $item->unidade,
            'qTrib' => $item->quantidade,
            'vUnTrib' => $preco,
            'vDesc' => $item->desconto_centavos > 0 ? Dinheiro::paraXml($item->desconto_centavos) : null,
            'indTot' => 1,
        ]);

        $make->tagimposto((object) ['item' => $n]);

        $base = $item->total_centavos - $item->desconto_centavos;
        $icms = $this->icms($make, $item, $base);
        $pis = $this->pisOuCofins($make, $item, $base, 'PIS', $item->regra->pis_cst, $item->regra->pis_aliquota);
        $cofins = $this->pisOuCofins($make, $item, $base, 'COFINS', $item->regra->cofins_cst, $item->regra->cofins_aliquota);
        $this->ibsECbs($make, $item, $base - $icms - $pis - $cofins);
    }

    /** @return int valor do imposto, em centavos */
    private function icms(Make $make, NotaItem $item, int $base): int
    {
        $regra = $item->regra;
        $comuns = ['item' => $item->ordem, 'orig' => $item->origem];

        if ($regra->icms_csosn !== null) {
            if (! in_array($regra->icms_csosn, self::CSOSN_SEM_VALOR, true)) {
                throw new NotaInvalida("CSOSN {$regra->icms_csosn} ainda não é suportado.");
            }

            $make->tagICMSSN((object) [...$comuns, 'CSOSN' => $regra->icms_csosn]);

            return 0;
        }

        if ($regra->icms_cst === '00') {
            $valor = Dinheiro::percentual($base, $regra->icms_aliquota);
            $make->tagICMS((object) [
                ...$comuns,
                'CST' => '00',
                'modBC' => 3, // valor da operação
                'vBC' => Dinheiro::paraXml($base),
                'pICMS' => $regra->icms_aliquota,
                'vICMS' => Dinheiro::paraXml($valor),
            ]);

            return $valor;
        }

        if (! in_array($regra->icms_cst, self::CST_SEM_VALOR, true)) {
            throw new NotaInvalida("CST {$regra->icms_cst} de ICMS ainda não é suportado.");
        }

        $make->tagICMS((object) [...$comuns, 'CST' => $regra->icms_cst]);

        return 0;
    }

    private function pisOuCofins(Make $make, NotaItem $item, int $base, string $imposto, string $cst, string $aliquota): int
    {
        $comAliquota = in_array($cst, self::PIS_COFINS_COM_ALIQUOTA, true);

        if (! $comAliquota && ! in_array($cst, [...self::PIS_COFINS_SEM_VALOR, ...self::PIS_COFINS_OUTRAS], true)) {
            throw new NotaInvalida("CST {$cst} de {$imposto} ainda não é suportado.");
        }

        $valor = $comAliquota ? Dinheiro::percentual($base, $aliquota) : 0;
        $tag = (object) [
            'item' => $item->ordem,
            'CST' => $cst,
            'vBC' => Dinheiro::paraXml($comAliquota ? $base : 0),
            "p{$imposto}" => $comAliquota ? $aliquota : '0.0000',
            "v{$imposto}" => Dinheiro::paraXml($valor),
        ];

        $imposto === 'PIS' ? $make->tagPIS($tag) : $make->tagCOFINS($tag);

        return $valor;
    }

    private function ibsECbs(Make $make, NotaItem $item, int $base): void
    {
        $regra = $item->regra;

        if ($regra->ibscbs_cst === null) {
            return; // o contador ainda não definiu
        }

        if ($regra->ibscbs_cst !== '000') {
            throw new NotaInvalida("CST {$regra->ibscbs_cst} de IBS/CBS ainda não é suportado.");
        }

        $uf = Dinheiro::percentual($base, (string) $regra->ibs_uf_aliquota);
        $municipio = Dinheiro::percentual($base, (string) $regra->ibs_municipio_aliquota);

        $make->tagIBSCBS((object) [
            'item' => $item->ordem,
            'CST' => $regra->ibscbs_cst,
            'cClassTrib' => $regra->ibscbs_cclasstrib,
            'vBC' => Dinheiro::paraXml($base),
            'vIBS' => Dinheiro::paraXml($uf + $municipio),
            'gIBSUF_pIBSUF' => $regra->ibs_uf_aliquota,
            'gIBSUF_vIBSUF' => Dinheiro::paraXml($uf),
            'gIBSMun_pIBSMun' => $regra->ibs_municipio_aliquota,
            'gIBSMun_vIBSMun' => Dinheiro::paraXml($municipio),
            'gCBS_pCBS' => $regra->cbs_aliquota,
            'gCBS_vCBS' => Dinheiro::paraXml(Dinheiro::percentual($base, (string) $regra->cbs_aliquota)),
        ]);
    }

    private function pagamentos(Make $make, Nota $nota): void
    {
        $make->tagpag((object) ['vTroco' => null]);

        foreach ($nota->pagamentos as $pagamento) {
            $forma = FormaPagamento::from($pagamento['forma']);

            $make->tagdetPag((object) [
                'indPag' => $forma->aPrazo() ? 1 : 0,
                'tPag' => $forma->codigo(),
                'vPag' => Dinheiro::paraXml($pagamento['valor_centavos']),
                'tpIntegra' => $forma->exigeIntegracao() ? 2 : null, // 2 = maquininha separada do sistema
            ]);
        }
    }

    /** Opcional no schema, mas alguns estados rejeitam a nota sem isto. */
    private function responsavelTecnico(Make $make): void
    {
        $responsavel = config()->array('nfe.responsavel_tecnico');

        if (! $responsavel['cnpj']) {
            return;
        }

        $make->taginfRespTec((object) [
            'CNPJ' => $responsavel['cnpj'],
            'xContato' => $responsavel['contato'],
            'email' => $responsavel['email'],
            'fone' => $responsavel['telefone'],
        ]);
    }

    /** Com inscrição estadual, o cliente é contribuinte; é o caso do produtor rural. */
    private function inscricao(Nota $nota): ?string
    {
        return ($nota->destinatario['inscricao_estadual'] ?? null) ?: null;
    }

    /** A biblioteca soma com float. Aqui a conta dela tem de bater com a nossa, em centavos. */
    private function conferirTotal(string $xml, Nota $nota): void
    {
        $dom = new DOMDocument;
        $dom->loadXML($xml);
        $vNF = $dom->getElementsByTagName('vNF')->item(0)?->textContent;

        if ($vNF !== Dinheiro::paraXml($nota->total_centavos)) {
            throw new LogicException("O total do XML ({$vNF}) não é o total da nota {$nota->id}.");
        }
    }
}
