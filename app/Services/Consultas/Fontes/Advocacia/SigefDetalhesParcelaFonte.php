<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteGovBrInfoSimples;

/**
 * INCRA/SIGEF — detalhe de UMA parcela certificada. É o elo que transforma "tem uma fazenda" em
 * "tem uma fazenda, o registro é este, e o cartório é aquele".
 *
 * Contratos: docs/provedores/incra/sigef.md (próprio) e
 * docs/provedores/infosimples/README.md (revenda, selecionada explicitamente).
 *
 * **Por que existe, se a `sigef_parcelas` já traz `matricula` e `cns`:** aprofunda a identificação
 * registral da descoberta. Este endpoint traz
 * `registro.cartorio` + `registro.municipio_uf`, que fecham a cadeia:
 *
 *   sigef_parcelas → detalhes-parcela → registradores_matricula
 *   "tem fazenda"          "onde está registrada"       "quem é o dono e que ônus tem"
 *
 * 🔴 **O campo que paga a chamada é `registro.situacao`.** "Não confirmado" significa que o INCRA
 * certificou o georreferenciamento mas o vínculo com o cartório NÃO está confirmado. Descobrir
 * isso aqui evita comprar o emolumento de uma matrícula que pode não
 * corresponder à parcela. O número da matrícula NUNCA viaja sem a situação ao lado.
 *
 * 🔴 **Não promove confiança.** Continua `REGISTRO_OFICIAL`: quem lê a matrícula é a matrícula.
 * Este endpoint reporta o que o INCRA diz sobre o vínculo registral, não o que o cartório diz —
 * `CONFIANCA_CONFIRMADO` exige o documento (regra 1 do PatrimonioService).
 *
 * ⚠️ **O alvo é a PARCELA, não a pessoa.** Segue o precedente da `registradores_matricula`: lê
 * `parcela_codigo` do alvo e **não** manda cpf/cnpj — o endpoint não os aceita, e mandar campo que
 * a origem não espera é `607`, que é faturado.
 */
class SigefDetalhesParcelaFonte extends FonteGovBrInfoSimples
{
    public function provider(): string
    {
        return (string) config('sigef.detalhes.provider', 'infosimples');
    }

    public function pronta(): bool
    {
        if ($this->provider() === 'infosimples') {
            return parent::pronta();
        }

        return $this->provider() === 'rpa_sigef_detalhes'
            && config('sigef.detalhes.habilitado', false)
            && $this->validadaParaPublico()
            && app(\App\Services\Rpa\RpaClient::class)->configurado();
    }

    public function chave(): string
    {
        return 'sigef_detalhes_parcela';
    }

    public function slug(): string
    {
        return 'incra/sigef/detalhes-parcela';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.sigef_detalhes_parcela', 1.00);
    }

    /**
     * Só é vendável quando o código da parcela existe — e ele vem da `sigef_parcelas`, nunca
     * digitado. Sem o gate, a fonte apareceria no catálogo de um alvo que não tem parcela nenhuma
     * e a chamada voltaria `606`/`607` faturado.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $this->codigoDe($alvo)) === 1;
    }

    /**
     * 🔴 NÃO chama `parent::params()`: a base injeta `cpf`/`cnpj` do alvo, e este endpoint só
     * aceita `codigo_parcela` + credencial. Param a mais é `607`, e `607` cobra.
     */
    public function params(array $alvo): array
    {
        if ($this->provider() === 'rpa_sigef_detalhes') {
            return ['codigo_parcela' => strtolower($this->codigoDe($alvo))];
        }

        return $this->credencialGovBr() + [
            'codigo_parcela' => $this->codigoDe($alvo),
        ];
    }

    protected function mapearSucesso(array $data): array
    {
        $parcela = is_array($data['informacoes_parcela'] ?? null) ? $data['informacoes_parcela'] : [];
        $registro = is_array($data['registro'] ?? null) ? $data['registro'] : [];
        $area = is_array($data['area_georreferenciada'] ?? null) ? $data['area_georreferenciada'] : [];

        [$municipio, $uf] = $this->municipioUf($registro['municipio_uf'] ?? null);

        return [
            'status' => $parcela === [] && $registro === [] ? 'Negativa' : 'Positiva',
            'nada_consta' => $parcela === [] && $registro === [],

            'codigo_parcela' => $this->texto($parcela['codigo'] ?? null),
            'denominacao' => $this->texto($parcela['denominacao'] ?? null),
            'area' => $this->texto($parcela['area'] ?? null),
            'situacao_parcela' => $this->texto($parcela['situacao'] ?? null),
            'data_entrada' => $this->texto($parcela['data_entrada'] ?? null),
            'responsavel_tecnico' => $this->texto($parcela['responsavel_tecnico'] ?? null),
            'documento_rt' => $this->texto($parcela['documento_rt'] ?? null),

            // O bloco que fecha a cadeia para o cartório.
            'cartorio' => $this->texto($registro['cartorio'] ?? null),
            'municipio' => $municipio,
            'uf' => $uf,
            'matricula' => $this->texto($registro['matricula'] ?? null),
            'cns' => $this->texto($registro['cnd'] ?? null),
            // 🔴 Sempre ao lado da matrícula. "Não confirmado" = o INCRA não confirma o vínculo
            // registral; pedir a matrícula nesse estado é apostar o emolumento.
            'registro_situacao' => $this->texto($registro['situacao'] ?? null),
            'registro_confirmado' => $this->confirmado($registro['situacao'] ?? null),

            'natureza' => $this->texto($area['natureza'] ?? null),
            'codigo_imovel' => $this->texto($area['codigo_imovel'] ?? null),

            'detentores' => array_values(array_filter(array_map(
                fn ($d) => is_array($d) ? array_filter([
                    'nome' => $this->texto($d['nome'] ?? null),
                    'cpf_cnpj' => $this->texto($d['cpf_cnpj'] ?? null),
                ]) : null,
                (array) ($data['identificacao_detentor'] ?? []),
            ))),

            // ⚠️ `vertices[]` e `limites[]` são DESCARTADOS de propósito: são centenas de pares de
            // coordenadas por parcela, sem uso jurídico nenhum, e inchariam o `resultado_dados`
            // (jsonb lido em toda leitura do dossiê). Quem precisa da poligonal usa o shapefile.
            'mensagem' => $this->texto($parcela['mensagem'] ?? null),
            'arquivo_rpa' => $data['arquivo_rpa'] ?? null,
        ];
    }

    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

    private function codigoDe(array $alvo): string
    {
        return trim((string) ($alvo['parcela_codigo'] ?? $alvo['codigo_parcela'] ?? ''));
    }

    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }

    /**
     * `municipio_uf` vem colado ("Caeté - MG"). Separar aqui evita que cada consumidor invente o
     * próprio split — e o `matric/pedido` exige os dois campos apartados.
     */
    private function municipioUf(mixed $valor): array
    {
        $texto = $this->texto($valor);
        if ($texto === null) {
            return [null, null];
        }

        if (preg_match('/^(.*?)\s*[-–]\s*([A-Za-z]{2})$/u', $texto, $m) === 1) {
            return [trim($m[1]), strtoupper($m[2])];
        }

        // Sem o sufixo de UF não dá para adivinhar: devolve o texto inteiro como município e deixa
        // a UF nula. Chutar UF aqui mandaria o pedido de matrícula para o estado errado.
        return [$texto, null];
    }

    /**
     * Três estados, nunca dois: confirmado / não confirmado / não sei. Tratar ausência como "não
     * confirmado" seria acusar pendência que a origem não afirmou.
     */
    private function confirmado(mixed $situacao): ?bool
    {
        $texto = $this->texto($situacao);
        if ($texto === null) {
            return null;
        }

        $normal = mb_strtolower($texto);

        if (str_contains($normal, 'não confirmado') || str_contains($normal, 'nao confirmado')) {
            return false;
        }

        return $normal === 'confirmado' ? true : null;
    }
}
