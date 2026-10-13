<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * ONR — Mapa do Registro de Imóveis (Operador Nacional do Registro de Imóveis).
 *
 * Responde a pergunta que nenhuma outra fonte do vertical responde: **em qual CARTÓRIO este imóvel
 * está registrado**, e sob quais matrículas. É a peça que liga o imóvel ao registro — e o par
 * natural da F6 (ARISP), onde a matrícula é pedida e o cartório precisa ser conhecido antes.
 *
 * Contrato da doc pública InfoSimples (`infosimples.com/consultas/onr-mapa-registro-imoveis/`,
 * colhida em 2026-07-30, sem chamada de descoberta):
 * - params: **`car`**, `camada`, `hash_endereco` — a doc não diz quais são obrigatórios (ela nunca
 *   diz; já custou `606` FATURADO duas vezes na `sncr/ccir`). O fluxo manda o **CAR**, que é o
 *   identificador que o produto já coleta e já valida em duas outras fontes;
 * - `data[0]`: **`cns_serventia`** (o código CNS do cartório competente), `matriculas`,
 *   `nome_imovel`, `codigo_imovel`, `area_hectares`, `area_quilometros_quadrados`, `modulo_fiscal`,
 *   `numero_certificado`, `data_certificado`, `numero_processo`, `municipio`/`cidade`, `estado`,
 *   `descricao_condicao`, `ind_status`, `ind_tipo`, `sr`, `codigo_profis`, `codigo_tema`,
 *   `nome_tema`.
 *
 * `hash_endereco` é gerado pela própria origem (busca por endereço no mapa) — não dá para fabricar,
 * então o ramo de endereço fica de fora até existir uma tela que o produza.
 *
 * Fonte de **DADO**: cartório e matrícula são identificação, não regularidade. Ausência de registro
 * aqui não é irregularidade do imóvel — é ausência no mapa do ONR.
 */
class OnrMapaRegistroImoveisFonte extends FonteDadosInfoSimples
{
    public function chave(): string
    {
        return 'onr_mapa_registro';
    }

    public function slug(): string
    {
        return 'onr/mapa-registro-imoveis';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.onr_mapa_registro', 1.00);
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    private function carDe(array $alvo): string
    {
        return trim((string) ($alvo['car'] ?? ''));
    }

    /**
     * `camada` sai de config e só vai junto quando preenchida: a doc pública lista o param sem dizer
     * os valores aceitos, e mandar um palpite é o caminho mais curto para um `606` faturado. Se o
     * primeiro smoke mostrar que a origem exige a camada, o valor entra por env — sem deploy.
     */
    public function params(array $alvo): array
    {
        $params = ['car' => $this->carDe($alvo)];

        $camada = trim((string) config('advocacia.onr.camada', ''));
        if ($camada !== '') {
            $params['camada'] = $camada;
        }

        return $params;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->carDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O mapa do serviço de registro de imóveis é consultado pelo número do CAR do imóvel. Informe o CAR no alvo — '
            .'a busca por endereço depende de um código gerado pela própria origem e ainda não está '
            .'disponível aqui.';
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'identificadores' => array_filter([
                // CNS é o identificador oficial do cartório — é com ele que se pede certidão depois.
                'cns_serventia' => $data['cns_serventia'] ?? null,
                'codigo_imovel' => $data['codigo_imovel'] ?? null,
                'numero_certificado' => $data['numero_certificado'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'dados' => array_filter([
                'nome_imovel' => $data['nome_imovel'] ?? null,
                'matriculas' => $data['matriculas'] ?? null,
                'municipio' => $data['municipio'] ?? ($data['cidade'] ?? null),
                'uf' => $data['estado'] ?? null,
                'area_hectares' => $data['area_hectares'] ?? null,
                'area_km2' => $data['area_quilometros_quadrados'] ?? null,
                'modulo_fiscal' => $data['modulo_fiscal'] ?? null,
                'data_certificado' => $data['data_certificado'] ?? null,
                'numero_processo' => $data['numero_processo'] ?? null,
                'condicao' => $data['descricao_condicao'] ?? null,
                'situacao' => $data['ind_status'] ?? null,
                'tipo' => $data['ind_tipo'] ?? null,
                'tema' => $data['nome_tema'] ?? null,
            ], fn ($v) => $v !== null && $v !== '' && $v !== []),
            'mensagem' => $this->mensagemDe($data),
        ];
    }

    private function mensagemDe(array $data): string
    {
        $cns = trim((string) ($data['cns_serventia'] ?? ''));

        return $cns === ''
            ? 'Imóvel localizado no mapa do serviço de registro de imóveis.'
            : "Imóvel registrado na serventia de CNS {$cns}.";
    }
}
