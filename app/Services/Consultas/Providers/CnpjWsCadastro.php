<?php

namespace App\Services\Consultas\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Reserva do cadastro CNPJ: a API pública da CNPJ.ws (`publica.cnpj.ws`), traduzida para o shape
 * da minhareceita.
 *
 * Existe porque a minhareceita caiu com `503` em 2026-09-30 (~20h, lote #815) e a BrasilAPI, que
 * roda por cima dela, caiu junto — o cadastro, a fonte grátis de TODO lote PJ, ficou sem origem.
 * A CNPJ.ws é montada do MESMO dump mensal da Receita, então o dado é o mesmo; o que muda é a
 * forma do JSON, e a tradução mora inteira aqui para que `CadastroFonte::normalizar()` continue
 * lendo um formato só.
 *
 * 🔴 Só reserva, nunca caminho principal: o plano público aceita **3 requisições por minuto por
 * IP** (`x-ratelimit-limit: 3`, medido em 2026-09-30). Por isso a página pública de CNPJ (tráfego
 * de robô de busca) não passa por aqui — ela queimaria a cota que o lote do cliente precisa.
 *
 * O que a CNPJ.ws NÃO traz e fica de fora: o histórico de forma de tributação (`regime_tributario`
 * da minhareceita). Sem ele o regime sai "Não informado" e o `RegimeEstimadoResolver` assume,
 * marcado "(estimado)" — o mesmo caminho de qualquer CNPJ que a RFB não publica.
 *
 * Contrato: docs/provedores/README.md (linha CNPJ.ws)
 */
class CnpjWsCadastro
{
    /** Código da situação cadastral no layout da RFB (o mesmo que a minhareceita devolve). */
    private const SITUACAO = [
        'NULA' => 1,
        'ATIVA' => 2,
        'SUSPENSA' => 3,
        'INAPTA' => 4,
        'BAIXADA' => 8,
    ];

    /**
     * @return array{0: int, 1: array<string, mixed>|null} [HTTP, raw no shape minhareceita]. O raw
     *                                                     só vem quando a resposta é 200 E traz o
     *                                                     estabelecimento — 200 vazio não é cadastro.
     */
    public function consultar(string $cnpj): array
    {
        $base = rtrim((string) config('consultas.providers.cnpjws.base_url', 'https://publica.cnpj.ws'), '/');
        $timeout = (int) config('consultas.providers.cnpjws.timeout', 15);

        $resp = Http::timeout($timeout)->acceptJson()->get("{$base}/cnpj/{$cnpj}");
        $json = $resp->json();

        if ($resp->status() !== 200 || ! is_array($json) || empty($json['estabelecimento']['cnpj'])) {
            return [$resp->status() === 200 ? 502 : $resp->status(), null];
        }

        return [200, $this->traduzir($json)];
    }

    /** @return array<string, mixed> */
    public function traduzir(array $j): array
    {
        $e = (array) ($j['estabelecimento'] ?? []);
        $simples = is_array($j['simples'] ?? null) ? $j['simples'] : [];
        $situacao = mb_strtoupper(trim((string) ($e['situacao_cadastral'] ?? '')));
        $principal = (array) ($e['atividade_principal'] ?? []);

        return [
            'cnpj' => $e['cnpj'] ?? null,
            'razao_social' => $j['razao_social'] ?? null,
            'nome_fantasia' => $e['nome_fantasia'] ?? null,
            'situacao_cadastral' => self::SITUACAO[$situacao] ?? null,
            'descricao_situacao_cadastral' => $situacao !== '' ? $situacao : null,
            'data_situacao_cadastral' => $e['data_situacao_cadastral'] ?? null,
            'descricao_motivo_situacao_cadastral' => $e['motivo_situacao_cadastral']['descricao'] ?? null,
            'situacao_especial' => $e['situacao_especial'] ?? null,
            'data_situacao_especial' => $e['data_situacao_especial'] ?? null,
            'porte' => isset($j['porte']['descricao']) ? mb_strtoupper((string) $j['porte']['descricao']) : null,
            'natureza_juridica' => $j['natureza_juridica']['descricao'] ?? null,
            'codigo_natureza_juridica' => isset($j['natureza_juridica']['id']) ? (int) $j['natureza_juridica']['id'] : null,
            'capital_social' => isset($j['capital_social']) ? (float) $j['capital_social'] : null,
            'identificador_matriz_filial' => ($e['tipo'] ?? null) === 'Matriz' ? 1 : 2,
            'data_inicio_atividade' => $e['data_inicio_atividade'] ?? null,
            'ddd_telefone_1' => $this->telefone($e['ddd1'] ?? null, $e['telefone1'] ?? null),
            'ddd_telefone_2' => $this->telefone($e['ddd2'] ?? null, $e['telefone2'] ?? null),
            'email' => $e['email'] ?? null,
            'uf' => $e['estado']['sigla'] ?? null,
            'cep' => $e['cep'] ?? null,
            'bairro' => $e['bairro'] ?? null,
            'numero' => $e['numero'] ?? null,
            // A minhareceita devolve o município em caixa alta e sem acento ("SAO BERNARDO DO
            // CAMPO"); quem casa cidade (CND Municipal, CEAT) normaliza, mas o formato fica igual
            // para não haver dois jeitos de a mesma empresa aparecer na ficha.
            'municipio' => isset($e['cidade']['nome']) ? mb_strtoupper(Str::ascii((string) $e['cidade']['nome'])) : null,
            'codigo_municipio_ibge' => $e['cidade']['ibge_id'] ?? null,
            'logradouro' => $e['logradouro'] ?? null,
            'complemento' => $e['complemento'] ?? null,
            'descricao_tipo_de_logradouro' => $e['tipo_logradouro'] ?? null,
            'cnae_fiscal' => isset($principal['id']) ? (int) $principal['id'] : null,
            'cnae_fiscal_descricao' => $principal['descricao'] ?? null,
            'cnaes_secundarios' => array_map(fn ($c) => [
                'codigo' => isset($c['id']) ? (int) $c['id'] : null,
                'descricao' => $c['descricao'] ?? null,
            ], (array) ($e['atividades_secundarias'] ?? [])),
            'qsa' => array_map(fn ($s) => [
                'nome_socio' => $s['nome'] ?? null,
                'cnpj_cpf_do_socio' => $s['cpf_cnpj_socio'] ?? null,
                'data_entrada_sociedade' => $s['data_entrada'] ?? null,
                'qualificacao_socio' => isset($s['qualificacao_socio']['descricao']) ? trim((string) $s['qualificacao_socio']['descricao']) : null,
                'identificador_de_socio' => match ($s['tipo'] ?? null) {
                    'Pessoa Jurídica' => 1,
                    'Pessoa Física' => 2,
                    'Estrangeiro' => 3,
                    default => null,
                },
            ], (array) ($j['socios'] ?? [])),
            'opcao_pelo_simples' => ($simples['simples'] ?? null) === 'Sim',
            'data_opcao_pelo_simples' => $simples['data_opcao_simples'] ?? null,
            'data_exclusao_do_simples' => $simples['data_exclusao_simples'] ?? null,
            'opcao_pelo_mei' => ($simples['mei'] ?? null) === 'Sim',
            'data_opcao_pelo_mei' => $simples['data_opcao_mei'] ?? null,
            'data_exclusao_do_mei' => $simples['data_exclusao_mei'] ?? null,
            'regime_tributario' => [],
            '_origem_cadastro' => 'cnpj.ws',
        ];
    }

    private function telefone(?string $ddd, ?string $numero): ?string
    {
        $tel = preg_replace('/\D/', '', (string) $ddd.(string) $numero);

        return $numero === null || $numero === '' ? null : $tel;
    }
}
