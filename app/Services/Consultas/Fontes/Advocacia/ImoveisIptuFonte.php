<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Imóveis no cadastro do IPTU de São Luís/MA pelo CPF/CNPJ (02/01/2027): inscrição e endereço de cada um. É a única
 * prefeitura atendida que lista imóveis sem login; por isso a fonte não pede cidade.
 *
 * O cadastro diz de quem a prefeitura cobra o imposto, não quem é o dono: quem confirma é a matrícula. Cada imóvel
 * vira um bem da ficha (`PatrimonioService::deImoveisIptu`) já com a inscrição que a certidão de IPTU pede.
 * Contrato: docs/provedores/prefeituras/sao-luis-stm.md.
 */
class ImoveisIptuFonte implements Fonte, FonteComprovanteFicha, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'imoveis_iptu';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'stm_sao_luis';
    }

    public function slug(): string
    {
        return 'prefeitura/ma/sao-luis/imoveis';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        return ['documento' => preg_replace('/\D/', '', (string) ($alvo['documento'] ?? ''))];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.imoveis_iptu', 2.99);
    }

    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array(strlen($this->params($alvo)['documento']), [11, 14], true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A busca de imóveis pelo IPTU precisa do CPF ou CNPJ completo.';
    }

    /** A relação sai na ficha, não em tabela de `registros[]`. */
    public function colunasComprovante(): array
    {
        return [];
    }

    public function fichasComprovante(array $bloco): array
    {
        $imoveis = (array) ($bloco['imoveis'] ?? []);

        return [[
            'titulo' => 'Imóveis no IPTU de São Luís/MA',
            'meta' => $bloco['mensagem'] ?? null,
            'itens' => [['rotulo' => 'Imóveis encontrados', 'valor' => (string) ($bloco['dados']['total_imoveis'] ?? count($imoveis))]],
            'listas' => [['titulo' => 'Inscrição e endereço', 'linhas' => array_map(
                fn ($i) => implode(' - ', array_filter([$i['inscricao_imobiliaria'] ?? null, $i['endereco'] ?? null])), $imoveis)]],
        ]];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $consultado = ['consultado_em' => now()->toIso8601String()];

        if ($status === 'sucesso') {
            $imoveis = array_map(fn ($i) => [
                'inscricao_imobiliaria' => (string) ($i['inscricao'] ?? ''),
                'endereco' => self::endereco((string) ($i['endereco'] ?? '')),
                'municipio' => 'São Luís',
                'uf' => 'MA',
            ], array_values((array) ($raw['imoveis'] ?? [])));
            $total = count($imoveis);

            return [$this->chave() => $consultado + [
                'status_consulta' => 'SUCESSO',
                'dados' => ['total_imoveis' => $total, 'municipio' => 'São Luís', 'uf' => 'MA'],
                'imoveis' => $imoveis,
                'mensagem' => ($total === 1 ? 'Consta 1 imóvel' : "Constam {$total} imóveis").' neste CPF/CNPJ no IPTU de São Luís.'
                    .(($raw['parcial'] ?? false) ? ' A lista da prefeitura é maior e não veio inteira.' : '')
                    .' O cadastro mostra de quem a prefeitura cobra o imposto; quem confirma o dono é a matrícula.',
            ]];
        }

        return match ($status) {
            'nao_encontrado' => [$this->chave() => $consultado + [
                'status_consulta' => 'NAO_ENCONTRADO',
                'mensagem' => 'Nenhum imóvel neste CPF/CNPJ no IPTU de São Luís. Imóvel em outra cidade ou em nome de outra pessoa não aparece aqui.',
            ]],
            'nao_aplicavel' => [$this->chave() => [
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]],
            default => [],
        };
    }

    /** "RUA X 17 BAIRRO - 65058762 QUADRA:R;" vira "RUA X 17 BAIRRO, CEP 65058-762, QUADRA R". */
    private static function endereco(string $bruto): string
    {
        $texto = (string) preg_replace('/\s*-?\s*\b(\d{5})(\d{3})\b\s*/', ', CEP $1-$2, ', $bruto);
        $texto = (string) preg_replace(['/\s*;\s*/', '/\s*:\s*/', '/\s+/', '/(\s*,\s*)+/'], [', ', ' ', ' ', ', '], $texto);

        return trim($texto, " ,.-\t");
    }
}
