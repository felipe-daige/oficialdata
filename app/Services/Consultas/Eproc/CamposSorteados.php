<?php

namespace App\Services\Consultas\Eproc;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Formulário eproc com nomes de campo SORTEADOS a cada carga (TRF2: JFRJ, JFES e 2º grau, medido em
 * 2026-10-07 e de novo em 16/11/2026). `txtNum41698c…` vira `txtNum92dd76…` na carga seguinte; só os
 * rótulos e os campos de infraestrutura (`hdnInfra*`, `sbmNovo`) são fixos.
 *
 * Traduz os nomes canônicos que o `EprocProvider` posta (os do TRF6/TJMG) para os da carga em mãos,
 * casando o `<label for>` pelo TEXTO → `id` do campo → `name`. O POST tem de usar a MESMA carga que
 * gerou os nomes (a sessão amarra os dois).
 *
 * 🔴 Faltou um rótulo, devolve nulo: nunca postar com campo adivinhado — um CPF no campo de nome da
 * parte devolveria "nada consta" de verdade para a pergunta errada.
 *
 * Spec: docs/produtos/monitoramento-processos/eproc-trf2.md.
 */
final class CamposSorteados
{
    /**
     * Rótulo normalizado (começo do texto) → nome canônico e família do nome real.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const ROTULOS = [
        'nº processo' => ['txtNumProcesso', '/^txtNum[0-9a-f]+$/'],
        'chave do processo' => ['txtNumChave', '/^txtNum[0-9a-f]+$/'],
        'chave documento' => ['txtNumChaveDocumento', '/^txtNum[0-9a-f]+$/'],
        'nome da parte' => ['txtStrParte', '/^txtStr[0-9a-f]+$/'],
        'pesquisa fonética' => ['chkFonetica', '/^chk[0-9a-f]+$/'],
        'oab' => ['txtStrOAB', '/^txtStr[0-9a-f]+$/'],
        'pessoa física' => ['rdoTipo', '/^rdo[0-9a-f]+$/'],
        'cpf' => ['txtCpfCnpj', '/^txt[0-9a-f]+$/'],
        'cnpj' => ['txtCpfCnpj', '/^txt[0-9a-f]+$/'],
    ];

    /** @return array<string, string>|null canônico → nome real, ou nulo se algum campo não casou */
    public static function mapear(string $html): ?array
    {
        $dom = new DOMDocument;
        // Entidades numéricas: o `<meta charset=iso-8859-1>` do eproc venceria a dica de UTF-8 e o
        // "Nº"/"física" virariam mojibake — e o rótulo deixaria de casar.
        $html = mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
        if (@$dom->loadHTML($html) === false) {
            return null;
        }
        $x = new DOMXPath($dom);

        $mapa = [];
        foreach ($x->query('//label[@for]') as $label) {
            if (! $label instanceof DOMElement) {
                continue;
            }
            $texto = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $label->textContent) ?? ''));
            $texto = rtrim($texto, ': ');
            foreach (self::ROTULOS as $rotulo => [$canonico, $familia]) {
                if (isset($mapa[$canonico]) || ! str_starts_with($texto, $rotulo)) {
                    continue;
                }
                $alvo = $x->query('//*[@id="'.$label->getAttribute('for').'"]')->item(0);
                $nome = $alvo instanceof DOMElement ? $alvo->getAttribute('name') : '';
                if (preg_match($familia, $nome) === 1) {
                    $mapa[$canonico] = $nome;
                }
                break;
            }
        }

        $esperados = array_unique(array_column(self::ROTULOS, 0));

        return count($mapa) === count($esperados) && count(array_unique($mapa)) === count($mapa) ? $mapa : null;
    }

    /**
     * Renomeia os campos canônicos para os da carga; os de infraestrutura e o captcha passam iguais.
     *
     * @param  array<string, mixed>  $campos
     * @param  array<string, string>  $mapa
     * @return array<string, mixed>
     */
    public static function renomear(array $campos, array $mapa): array
    {
        $saida = [];
        foreach ($campos as $nome => $valor) {
            $saida[$mapa[$nome] ?? $nome] = $valor;
        }

        return $saida;
    }
}
