<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteRecusaDefinitiva;
use App\Services\Consultas\Providers\PresconSituacaoProvider;
use App\Support\Consultas\InscricaoImobiliaria;

/**
 * Situação fiscal do IMÓVEL (07/12/2026): IPTU do exercício em aberto e débitos em dívida ativa,
 * lidos no sistema da prefeitura pela inscrição imobiliária. É DADO, não certidão: não tem número,
 * validade nem fé pública. Para o documento existe a irmã `cnd_imovel_municipal`.
 *
 * Felipe (06-07/12/2026, pedido do cliente da conta 165): oferecer as duas e o usuário escolher.
 * Mesma entrada da certidão (cidade numa lista fechada + inscrição) e cobertura PRÓPRIA, no mapa
 * `consultas.situacao_fiscal_imovel.municipios`: há cidade com situação e sem certidão online
 * (Itapecerica da Serra, onde a certidão é pedido manual) e o contrário. Cidade escolhida fora
 * deste mapa é recusada antes de cobrar (`foraDeCobertura`), e a inscrição fora do formato do
 * sistema da prefeitura também (`recusaDefinitiva`): sem isso ela ia à fila, voltava "não
 * encontrada" sem tocar a origem e gastava a cota (protocolo 1334, 08/12/2026).
 *
 * Provider roteador `prefeitura_situacao`, que escolhe o driver pelo `sistema` da linha do mapa.
 * Contrato dos drivers: `docs/provedores/prefeituras/README.md`.
 */
class SituacaoFiscalImovelFonte implements Fonte, FonteCoberturaAlvo, FonteRecusaDefinitiva
{
    public function chave(): string
    {
        return 'situacao_fiscal_imovel';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'prefeitura_situacao';
    }

    public function slug(): string
    {
        return 'prefeitura/situacao-fiscal-imovel';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        $municipio = $this->municipioDoAlvo($alvo) ?? [];

        return [
            'inscricao' => $this->inscricao($alvo),
            // O driver de SP devolve a inscrição como foi digitada (o robô usa só os dígitos).
            'inscricao_informada' => $this->inscricao($alvo),
            'sistema' => (string) ($municipio['sistema'] ?? ''),
            'base_url' => (string) ($municipio['base_url'] ?? ''),
            'app' => (string) ($municipio['app'] ?? ''),
            'municipio' => (string) ($municipio['nome'] ?? ''),
            'uf' => strtoupper((string) ($municipio['uf'] ?? '')),
        ];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** R$ 2,99 na tela (Felipe, 07/12/2026). A origem é gratuita e sem captcha. */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.situacao_fiscal_imovel', 2.99);
    }

    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->municipioDoAlvo($alvo) !== null && $this->inscricao($alvo) !== ''
            && $this->recusaDefinitiva($alvo) === null;
    }

    /**
     * Inscrição que o sistema da prefeitura não aceita, dita antes de cobrar. Só fala quando a cidade
     * está no mapa e há inscrição: cidade fora é `foraDeCobertura`, inscrição vazia é falta de dado.
     */
    public function recusaDefinitiva(array $alvo): ?string
    {
        $municipio = $this->municipioDoAlvo($alvo);
        $inscricao = $this->inscricao($alvo);
        if ($municipio === null || $inscricao === '') {
            return null;
        }

        return match ($municipio['sistema']) {
            'prescon' => PresconSituacaoProvider::mascarar($inscricao) === null
                ? "A inscrição imobiliária de {$municipio['nome']} tem 18 dígitos (99999.99.99.9999.99.999). Confira o número no carnê do IPTU."
                : null,
            // O formulário de SP recusa dígito errado antes de emitir, e a recusa gastaria captcha.
            'sp_certidao_anonima' => InscricaoImobiliaria::normalizar('sp_certidao_anonima', $inscricao) === null
                ? "O SQL do imóvel de {$municipio['nome']} tem 11 dígitos, com o dígito verificador (000.000.0000-0), e este não confere. Confira no carnê do IPTU."
                : null,
            default => null,
        };
    }

    public function foraDeCobertura(array $alvo): ?string
    {
        if ($this->chavePrefeitura($alvo) === '' || $this->municipioDoAlvo($alvo) !== null) {
            return null;
        }

        $atendidas = implode(', ', array_column(self::opcoesPrefeitura(), 'label'));

        return 'A situação fiscal do imóvel ainda não é consultada nesta cidade.'
            .($atendidas !== '' ? " Cidades atendidas: {$atendidas}." : '');
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->foraDeCobertura($alvo)
            ?? $this->recusaDefinitiva($alvo)
            ?? 'A situação fiscal do imóvel precisa da cidade (na lista) e da inscrição imobiliária do carnê do IPTU.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $inscricao = trim((string) ($raw['inscricao'] ?? '')) ?: null;

        if ($status === 'sucesso') {
            $iptu = array_map(fn ($l) => $this->linha($l), (array) ($raw['iptu_em_aberto'] ?? []));
            $divida = array_map(fn ($l) => $this->linha($l), (array) ($raw['divida_ativa'] ?? []));
            $temDebito = (bool) ($raw['tem_debito'] ?? ($iptu !== [] || $divida !== []));
            $onde = ($m = trim((string) ($raw['municipio'] ?? ''))) !== '' ? " na Prefeitura de {$m}" : '';
            // São Paulo sem login: a prefeitura diz SE há débito, não quanto. Total desconhecido não
            // vira R$ 0,00, que leria como "nada a pagar".
            $semValores = ($raw['valores_informados'] ?? true) === false;
            if ($semValores) {
                return $this->bloco([
                    'status_consulta' => 'SUCESSO',
                    'identificadores' => array_filter(['inscricao_imobiliaria' => $inscricao]),
                    'dados' => [
                        'situacao_fiscal' => $temDebito ? 'Com débitos em aberto' : 'Sem débitos em aberto',
                        'municipio' => trim((string) ($raw['municipio'] ?? '')) ?: null,
                        'total_iptu_em_aberto' => null,
                        'total_divida_ativa' => null,
                        'valores_debitos' => 'A prefeitura não informa os valores nesta consulta: o extrato pede o login do dono do imóvel.',
                        'iptu_em_aberto' => [],
                        'divida_ativa' => [],
                    ],
                    'mensagem' => ($temDebito
                            ? "Constam débitos do imóvel{$onde} (IPTU ou dívida ativa), sem os valores."
                            : "Não constam débitos em aberto do imóvel{$onde}.")
                        .' Consulta à situação, não é certidão: não tem número, validade nem fé pública.',
                    'consultado_em' => now()->toIso8601String(),
                ]);
            }

            return $this->bloco([
                'status_consulta' => 'SUCESSO',
                'identificadores' => array_filter(['inscricao_imobiliaria' => $inscricao]),
                'dados' => [
                    'situacao_fiscal' => $temDebito ? 'Com débitos em aberto' : 'Sem débitos em aberto',
                    'municipio' => trim((string) ($raw['municipio'] ?? '')) ?: null,
                    'total_iptu_em_aberto' => self::reais((float) ($raw['total_iptu'] ?? 0)),
                    'total_divida_ativa' => self::reais((float) ($raw['total_divida'] ?? 0)),
                    'iptu_em_aberto' => $iptu,
                    'divida_ativa' => $divida,
                ],
                'mensagem' => ($temDebito
                        ? "Constam débitos do imóvel{$onde}."
                        : "Não constam débitos em aberto do imóvel{$onde}.")
                    .' Consulta à situação, não é certidão: não tem número, validade nem fé pública.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status_consulta' => 'NAO_ENCONTRADO',
                'identificadores' => array_filter(['inscricao_imobiliaria' => $inscricao]),
                'mensagem' => trim((string) ($raw['mensagem'] ?? ''))
                    ?: 'A prefeitura não reconheceu esta inscrição. Confira o número no carnê do IPTU.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    /** @return array{nome: string, uf: string, sistema: string, base_url: string, app?: string}|null */
    public function municipioDoAlvo(array $alvo): ?array
    {
        $mapa = (array) config('consultas.situacao_fiscal_imovel.municipios', []);
        $municipio = $mapa[$this->chavePrefeitura($alvo)] ?? null;

        return is_array($municipio)
            && ($municipio['base_url'] ?? '') !== ''
            && ($municipio['sistema'] ?? '') !== ''
            && ($municipio['ativo'] ?? true) !== false
            ? $municipio
            : null;
    }

    /**
     * Cidades atendidas, no formato da lista da tela (`valor` = chave do mapa, `label` = Cidade/UF).
     *
     * @return list<array{valor: string, label: string}>
     */
    public static function opcoesPrefeitura(): array
    {
        $opcoes = [];
        foreach ((array) config('consultas.situacao_fiscal_imovel.municipios', []) as $chave => $municipio) {
            if (! is_array($municipio) || ($municipio['nome'] ?? '') === '' || ($municipio['base_url'] ?? '') === ''
                || ($municipio['ativo'] ?? true) === false) {
                continue;
            }
            $opcoes[] = ['valor' => (string) $chave, 'label' => $municipio['nome'].'/'.strtoupper((string) ($municipio['uf'] ?? ''))];
        }
        usort($opcoes, fn ($a, $b) => strcmp($a['label'], $b['label']));

        return $opcoes;
    }

    public static function reais(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    /** @return array{exercicio: string, tributo: string, total: string} */
    private function linha(mixed $linha): array
    {
        $linha = (array) $linha;

        return [
            'exercicio' => (string) ($linha['exercicio'] ?? ''),
            'tributo' => (string) ($linha['tributo'] ?? ''),
            'total' => self::reais((float) ($linha['total'] ?? 0)),
        ];
    }

    private function chavePrefeitura(array $alvo): string
    {
        return strtolower(trim((string) ($alvo['imovel_prefeitura'] ?? '')));
    }

    private function inscricao(array $alvo): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) ($alvo['inscricao_imobiliaria'] ?? '')) ?? '');
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null && $v !== []),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
