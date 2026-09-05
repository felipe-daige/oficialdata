<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * SPU — Certidão de imóveis da União.
 *
 * Irmã documental da `spu_dados_imoveis`: aquela entrega a FICHA (o que a SPU sabe), esta entrega o
 * **documento oponível** — com `codigo_controle`, data/hora de emissão e o veredito
 * `conseguiu_emitir_certidao_negativa`. Por isso estende `FonteCertidaoInfoSimples`: alimenta a
 * tabela `certidoes` e entra no alerta de vencimento junto com as demais, sem código novo.
 *
 * Contrato da doc pública InfoSimples (`infosimples.com/consultas/sefaz-spu-certidao-imoveis/`,
 * colhida em 2026-07-30): params `cnpj`, `cpf`, `rip` e **`tipo_certidao`**. `data[0]` traz
 * `detalhes_primeiro_resultado{}` com `codigo_controle`, `conseguiu_emitir_certidao_negativa`,
 * `data_emissao`, `hora_emissao`, `numero_rip`, `titulo`, `mensagem`, `cpf_cnpj` (+normalizado),
 * `responsavel`, `regime_utilizacao`, `natureza`, `conceituacao`, `fracao_ideal`,
 * `area_total_terreno`, `area_total_uniao` e o endereço (`endereco`, `bairro`, `cidade`, `uf`,
 * `cep`, `complemento`).
 *
 * ⚠️ **`tipo_certidao` cheira a eixo de produto — e eixo de produto já mentiu aqui.** No
 * `tce/sp/certidao-apenados` o painel documentava os valores INVERTIDOS (`1` e `2` trocados), e o
 * default errado teria vendido certidão de repasse a quem perguntava sobre licitação. Por isso o
 * valor sai de env (`ADVOCACIA_SPU_TIPO_CERTIDAO`) e **nasce vazio**: sem valor, o param não é
 * enviado e a origem aplica o default dela — o primeiro smoke mostra qual é, e aí a decisão é
 * consciente. Nunca chutar o número.
 *
 * ⚠️ `conseguiu_emitir_certidao_negativa = false` **não é "Positiva"** por si (lição do
 * `antecedentes_sp`): sem `codigo_controle` é falha de emissão, e falha de emissão é INDETERMINADO.
 */
class SpuCertidaoImoveisFonte extends FonteCertidaoInfoSimples
{
    public function chave(): string
    {
        return 'spu_certidao_imoveis';
    }

    public function slug(): string
    {
        return 'sefaz/spu/certidao-imoveis';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.spu_certidao_imoveis', 1.00);
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function params(array $alvo): array
    {
        $params = parent::params($alvo);

        $rip = trim((string) ($alvo['rip'] ?? ''));
        if ($rip !== '') {
            $params['rip'] = $rip;
        }

        $tipo = $this->tipoCertidao();
        if ($tipo !== '') {
            $params['tipo_certidao'] = $tipo;
        }

        return $params;
    }

    private function tipoCertidao(): string
    {
        return trim((string) config('advocacia.spu.tipo_certidao', ''));
    }

    /**
     * `tipo_certidao` é OBRIGATÓRIO — provado no smoke de 2026-07-30, que sem ele levou
     * `606: "É necessário informar o parâmetro 'tipo_certidao'"` **FATURADO** (R$ 0,24). Sem valor
     * configurado a fonte fica INDISPONÍVEL: chamar seria comprar o mesmo erro toda vez.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && $this->tipoCertidao() !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->tipoCertidao() === ''
            ? 'A certidão da SPU exige o tipo de certidão configurado (ADVOCACIA_SPU_TIPO_CERTIDAO).'
            : parent::motivoIndisponivel($alvo);
    }

    protected function mapearSucesso(array $data): array
    {
        // A origem embrulha o resultado em `detalhes_primeiro_resultado` — ler `data[0]` direto
        // devolveria bloco vazio com `200` na mão, que é o pior dos mundos (cobra e não mostra).
        $d = is_array($data['detalhes_primeiro_resultado'] ?? null)
            ? $data['detalhes_primeiro_resultado']
            : $data;

        // A certidão fala de UM imóvel, mas a origem devolve a relação inteira do titular (14 na
        // Petrobras, `{numero_rip, endereco}`). Descartar perderia de graça a lista que o
        // `spu_dados_imoveis` cobra para mostrar.
        $imoveis = array_values(array_filter(
            (array) ($data['lista_imoveis'] ?? []),
            fn ($i) => is_array($i) && $i !== [],
        ));

        $codigo = trim((string) ($d['codigo_controle'] ?? ''));
        $negativa = array_key_exists('conseguiu_emitir_certidao_negativa', $d)
            ? (bool) $d['conseguiu_emitir_certidao_negativa']
            : null;

        return [
            // Sem código de controle não há documento: `false` aí é falha de emissão, não veredito
            // contra o alvo (mesma regra do `antecedentes_sp` e do `pref/sp/sao-paulo/iptu`).
            'status' => match (true) {
                $negativa === true => 'Negativa',
                $negativa === false && $codigo !== '' => 'Positiva',
                default => 'INDETERMINADO',
            },
            // Chaves no vocabulário que `blocoCertidao` já renderiza (código, emissão, município,
            // UF) — inventar nome próprio aqui deixaria o campo pago invisível no card.
            'certidao_codigo' => $codigo !== '' ? $codigo : null,
            'emissao_data' => $this->emissao($d),
            'municipio' => $d['cidade'] ?? null,
            'uf' => $d['uf'] ?? null,
            'titulo' => $d['titulo'] ?? null,
            'mensagem' => $d['mensagem'] ?? null,
            'rip' => $d['numero_rip'] ?? null,
            'responsavel' => $d['responsavel'] ?? null,
            'documento_titular' => $d['normalizado_cpf_cnpj'] ?? ($d['cpf_cnpj'] ?? null),
            'regime_utilizacao' => $d['regime_utilizacao'] ?? null,
            'natureza' => $d['natureza'] ?? null,
            'conceituacao' => $d['conceituacao'] ?? null,
            'fracao_ideal' => $d['fracao_ideal'] ?? null,
            'area_total_terreno' => $d['area_total_terreno'] ?? null,
            'area_total_uniao' => $d['area_total_uniao'] ?? null,
            'endereco' => $this->enderecoDe($d),
            'imoveis_do_titular' => $imoveis,
            'total_imoveis' => $imoveis === [] ? null : count($imoveis),
        ];
    }

    private function enderecoDe(array $d): ?string
    {
        $partes = array_filter([
            trim((string) ($d['endereco'] ?? '')),
            trim((string) ($d['complemento'] ?? '')),
            trim((string) ($d['bairro'] ?? '')),
            implode('/', array_filter([
                trim((string) ($d['cidade'] ?? '')),
                trim((string) ($d['uf'] ?? '')),
            ])),
            trim((string) ($d['cep'] ?? '')),
        ], fn ($p) => $p !== '' && $p !== '/');

        return $partes === [] ? null : implode(', ', $partes);
    }

    private function emissao(array $d): ?string
    {
        $data = trim((string) ($d['data_emissao'] ?? ''));
        $hora = trim((string) ($d['hora_emissao'] ?? ''));

        return match (true) {
            $data === '' => null,
            $hora === '' => $data,
            default => "{$data} {$hora}",
        };
    }
}
