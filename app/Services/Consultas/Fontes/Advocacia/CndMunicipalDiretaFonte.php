<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;

/**
 * CND Municipal emitida DIRETO no sistema da prefeitura, para municípios que o provedor não cobre.
 *
 * A `cnd_municipal` (InfoSimples) atende 78 prefeituras. Fora dessa lista não havia caminho nenhum
 * — nem pago: o cliente ouvia "não temos" e ia ao site da prefeitura na mão. Esta fonte fecha esse
 * buraco onde a prefeitura publica a certidão de graça no próprio sistema.
 *
 * **Cobertura: `config('consultas.cnd_municipal_direta.municipios')`.** Hoje Piumhi/MG, que foi o
 * pedido que originou a fonte. Município novo do mesmo sistema (WebCidadão, da Memory) entra com
 * UMA LINHA de config — o código do município (`codAux`) é o que muda.
 *
 * 🔴 **É certidão de verdade, com documento da ORIGEM.** Diferente da CETESB e do SIAM, que
 * respondem uma tela e obrigam a um comprovante nosso, aqui a prefeitura emite PDF com número de
 * controle, chave de autenticidade e QR de validação. Por isso a fonte alimenta `certidoes`
 * (alertas de vencimento incluídos) e o arquivo entregue é o oficial, não uma transcrição.
 *
 * ✅ **CPF e CNPJ** — o formulário da origem tem um campo só, rotulado "CPF/CNPJ", e a busca é a
 * mesma nos dois. Não há gate de env por pessoa: não existe chamada paga a proteger.
 *
 * ⚠️ **Consome resolução de captcha** (dinheiro nosso, ~US$ 0,0008), embora a origem seja gratuita.
 * O preço cobrado do cliente é o da CND municipal e já embute isso com folga.
 */
class CndMunicipalDiretaFonte implements Fonte, FonteDocumentoOficialDaOrigem, FonteDocumentoVigente
{
    public function chave(): string
    {
        return 'cnd_municipal_direta';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'webcidadao';
    }

    public function slug(): string
    {
        return 'webcidadao/certidao-debitos';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        $municipio = $this->municipioDoAlvo($alvo);

        return [
            'documento' => $this->documento($alvo),
            'cod_aux' => (string) ($municipio['cod_aux'] ?? ''),
            'municipio' => (string) ($municipio['nome'] ?? ($alvo['municipio'] ?? '')),
            'uf' => strtoupper((string) ($municipio['uf'] ?? ($alvo['uf'] ?? ''))),
        ];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Sim: a prefeitura emite documento com prazo ("Validade do documento: 60 DIAS"). É isto que
     * faz a consulta virar linha em `certidoes` e entrar nos alertas de vencimento.
     */
    public function documentoComVigencia(): bool
    {
        return true;
    }

    /** O bloco já nasce no vocabulário do `CertidaoRegistro` — não há o que traduzir. */
    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnd_municipal_direta', 1.00);
    }

    public function pronta(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        );
    }

    /**
     * Só roda quando o município do alvo está na cobertura. Fora dela a fonte se cala — e como o
     * município vem da fonte `cadastro` (minhareceita, PJ-only), alvo CPF só chega aqui com o
     * município preenchido no cadastro do consultado.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->documento($alvo) !== '' && $this->municipioDoAlvo($alvo) !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->documento($alvo) === '') {
            return 'A CND municipal precisa do CNPJ ou CPF do consultado.';
        }

        $cidade = trim((string) ($alvo['municipio'] ?? ''));
        $uf = strtoupper((string) ($alvo['uf'] ?? ''));

        if ($cidade === '' || $uf === '') {
            return 'CND Municipal não consultada: município/UF do consultado não identificado. '
                .'Cadastre o município na ficha para consultar.';
        }

        return "A prefeitura de {$cidade}/{$uf} não emite certidão pelo caminho direto. "
            .'Os municípios atendidos por este caminho estão na vitrine da fonte.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $municipio = trim((string) ($raw['municipio'] ?? ''));

            return $this->bloco([
                // `status` (e não `status_consulta`) é o que o `CertidaoRegistro` lê para gravar a
                // certidão e o que o presenter usa para pintar o badge Negativa/Positiva.
                'status' => $raw['status'] ?? 'INDETERMINADO',
                'municipio' => $municipio !== '' ? $municipio : null,
                // A UF vai no bloco porque a fonte SABE qual é (está na cobertura): sem ela o card
                // sairia "CND Municipal" sem estado, dependendo de um fallback do alvo.
                'uf' => strtoupper(trim((string) ($raw['uf'] ?? ''))) ?: null,
                'tipo_documento' => $raw['tipo'] ?? null,
                'certidao_codigo' => $raw['numero_controle'] ?? null,
                'chave_autenticidade' => $raw['chave_autenticidade'] ?? null,
                'emissao_data' => $raw['emissao_data'] ?? null,
                'data_validade' => $this->validade($raw),
                'contribuinte' => $raw['contribuinte'] ?? null,
                'endereco' => $raw['endereco'] ?? null,
                'url_validacao' => $raw['url_validacao'] ?? null,
                'mensagem' => $this->frase($raw),
                // Lido e APAGADO pelo job depois de arquivar o PDF — nunca chega ao banco.
                'comprovante_bytes_base64' => $raw['certidao_pdf_base64'] ?? null,
                'comprovante_sha256' => $raw['certidao_pdf_sha256'] ?? null,
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco([
                // 🔴 NÃO é Negativa. Não ter cadastro na prefeitura não certifica ausência de
                // débito — certifica que o município não conhece este documento. Chamar isso de
                // "nada consta" venderia regularidade que a origem não afirmou.
                'status' => 'NAO_ENCONTRADA',
                'municipio' => trim((string) ($raw['municipio'] ?? '')) ?: null,
                'mensagem' => trim((string) ($raw['mensagem'] ?? ''))
                    ?: 'O consultado não tem cadastro nesta prefeitura, então não há certidão a emitir.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    /**
     * A prefeitura publica a validade em DIAS ("Validade do documento: 60 DIAS"), não como data.
     * Sem esta conversão o `CertidaoRegistro` gravaria a certidão sem `valida_ate` e ela ficaria
     * fora dos alertas de vencimento — o mesmo bug que Belo Horizonte teve em 2026-08-22.
     */
    private function validade(array $raw): ?string
    {
        $dias = (int) ($raw['validade_dias'] ?? 0);

        if ($dias <= 0) {
            return null;
        }

        $emissao = \App\Support\DataBr::parse((string) ($raw['emissao_data'] ?? '')) ?? now();

        return $emissao->copy()->addDays($dias)->format('d/m/Y');
    }

    private function frase(array $raw): string
    {
        $municipio = trim((string) ($raw['municipio'] ?? ''));
        $onde = $municipio !== '' ? " de {$municipio}" : ' municipal';

        return match ($raw['status'] ?? null) {
            'Negativa' => "Certidão negativa{$onde}: não constam débitos com a Fazenda Pública Municipal.",
            'Positiva com efeito de negativa' => "Certidão positiva com efeito de negativa{$onde}: há débitos, "
                .'mas com exigibilidade suspensa ou garantida.',
            'Positiva' => "Certidão positiva{$onde}: constam débitos com a Fazenda Pública Municipal.",
            default => trim((string) ($raw['mensagem'] ?? ''))
                ?: "A prefeitura emitiu a certidão{$onde}, mas o tipo não pôde ser lido no documento.",
        };
    }

    private function documento(array $alvo): string
    {
        return preg_replace(
            '/\D/',
            '',
            (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''),
        ) ?? '';
    }

    /**
     * Município do alvo dentro da cobertura, ou `null`.
     *
     * @return array{cod_aux: string, nome: string, uf: string, sistema: string}|null
     */
    private function municipioDoAlvo(array $alvo): ?array
    {
        $uf = strtolower(trim((string) ($alvo['uf'] ?? '')));
        $cidade = static::normalizarCidade((string) ($alvo['municipio'] ?? ''));

        if ($uf === '' || $cidade === '') {
            return null;
        }

        $municipio = config('consultas.cnd_municipal_direta.municipios')[$uf.':'.$cidade] ?? null;

        return is_array($municipio) && ($municipio['cod_aux'] ?? '') !== '' ? $municipio : null;
    }

    /** "São Paulo" → "sao-paulo". Mesma normalização da `cnd_municipal`, para os mapas casarem. */
    public static function normalizarCidade(string $cidade): string
    {
        $limpa = strtr(mb_strtolower(trim($cidade)), [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'õ' => 'o', 'ô' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);

        return trim(preg_replace('/[^a-z0-9]+/', '-', $limpa) ?? '', '-');
    }

    /**
     * Cobertura para a vitrine, agrupada por UF: `['MG' => ['Piumhi']]`.
     *
     * Fonte única do painel de cobertura do catálogo (`_catalogo-coberturas`) e de `cobertura()`.
     * Só entra município com `cod_aux`: sem o código o caminho direto não roda, e anunciar a
     * cidade seria prometer no card o que `aplicavelPara()` recusa no checkout.
     *
     * @return array<string, list<string>>
     */
    public static function coberturaPorUf(): array
    {
        $porUf = [];

        foreach ((array) config('consultas.cnd_municipal_direta.municipios', []) as $municipio) {
            if (! is_array($municipio)
                || ($municipio['nome'] ?? '') === ''
                || ($municipio['cod_aux'] ?? '') === '') {
                continue;
            }

            $porUf[strtoupper(trim((string) ($municipio['uf'] ?? '')))][] = (string) $municipio['nome'];
        }

        foreach ($porUf as $uf => $cidades) {
            $cidades = array_values(array_unique($cidades));
            sort($cidades);
            $porUf[$uf] = $cidades;
        }

        ksort($porUf);

        return $porUf;
    }

    /**
     * Cobertura achatada: quais municípios este caminho atende hoje.
     *
     * @return list<string> ex.: ["Piumhi/MG"]
     */
    public static function cobertura(): array
    {
        $municipios = [];

        foreach (static::coberturaPorUf() as $uf => $cidades) {
            foreach ($cidades as $cidade) {
                $municipios[] = $cidade.'/'.$uf;
            }
        }

        sort($municipios);

        return $municipios;
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
