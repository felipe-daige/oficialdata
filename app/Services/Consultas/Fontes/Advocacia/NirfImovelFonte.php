<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * NIRF/CIB — Certidão de Regularidade Fiscal de Imóvel Rural da Receita Federal.
 *
 * Contrato da doc pública InfoSimples (2026-07-28), sem chamada de descoberta: params `cib` e
 * `nirf` (um dos dois). `data[0]`: `negativa` (bool), `validade_data`, `consulta_comprovante`,
 * `nirf`, `nome_imovel`, `nome`, `cpf`/`cnpj`, `area`, `endereco_municipio`, `endereco_uf`
 * (+ `normalizado_*`).
 *
 * É CERTIDÃO, não ficha — traz veredito, validade e comprovante. Por isso estende
 * `FonteCertidaoInfoSimples`: alimenta a tabela `certidoes` e ganha o alerta de vencimento junto
 * com as demais, sem código novo. O `negativa` (bool) é traduzido no vocabulário compartilhado
 * Negativa/Positiva que o `CertidaoBadge` já classifica.
 */
class NirfImovelFonte extends FonteCertidaoInfoSimples implements FonteComDiagnostico
{
    /**
     * O `620` daqui é a Receita dizendo que **não tem dados suficientes** sobre o imóvel — a mesma
     * semântica do `611` da CND Federal —, e não o `620` de autorização pendente do GOV.BR: esta
     * fonte não tem credencial de solicitante nem portal onde autorizar coisa alguma.
     *
     * Este é o caso que originou a feature: o texto global mandava "resolver uma autorização prévia
     * no portal do próprio órgão", e o cliente que pagou R$ 0,26 saía atrás de uma tela que não
     * existe. O `normalizar()` abaixo já impede o card de falha no caminho normal (persiste
     * INDETERMINADO); este override cobre o caminho em que o card de falha aparece mesmo assim —
     * bloco vazio por qualquer motivo — para que a orientação errada não volte por outra porta.
     *
     * @return array{rotulo:string,texto:string,responsavel:string}|null
     */
    public function diagnosticoDe(int $codigo, array $raw = []): ?array
    {
        if ($codigo !== 620) {
            return null;
        }

        return [
            'rotulo' => 'Receita não emitiu a certidão',
            'texto' => 'A Receita Federal informou que os dados disponíveis sobre este imóvel são '
                .'insuficientes para emitir a certidão pela internet. Não é irregularidade do '
                .'imóvel nem falha de cadastro seu, e não há autorização a fazer em portal nenhum: '
                .'a regularização é presencial, na unidade da Receita. Repetir a consulta é cobrado '
                .'e devolve a mesma resposta.',
            'responsavel' => 'origem',
            // O texto acima afirma que repetir não muda nada — então o botão "Reconsultar" não pode
            // ficar ao lado dele. Sem esta linha o card dizia "repetir é cobrado e devolve a mesma
            // resposta" E oferecia o botão logo abaixo: o cliente lê, clica no que está à mão e paga
            // R$ 0,26 pelo mesmo erro. É a única fonte hoje com evidência PAGA de que a repetição é
            // inútil (smoke de 2026-07-30), e por isso a única que declara o eixo.
            'reconsulta_util' => false,
        ];
    }

    public function chave(): string
    {
        return 'nirf_imovel';
    }

    public function slug(): string
    {
        return 'receita-federal/nirf';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.nirf_imovel', 1.00);
    }

    /** NIRF tem precedência sobre CIB: identifica o imóvel direto, sem passar pelo cadastro. */
    public function params(array $alvo): array
    {
        $nirf = preg_replace('/[^0-9A-Za-z]/', '', (string) ($alvo['nirf'] ?? ''));
        if ($nirf !== '') {
            return ['nirf' => $nirf];
        }

        return ['cib' => preg_replace('/[^0-9A-Za-z]/', '', (string) ($alvo['cib'] ?? ''))];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ($this->params($alvo)['nirf'] ?? '') !== ''
            || ($this->params($alvo)['cib'] ?? '') !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão de imóvel rural exige o NIRF ou o CIB do imóvel.';
    }

    /**
     * ⚠️ **O `620` desta fonte NÃO é o `620` do GOV.BR.** Aqui não existe credencial de solicitante:
     * o `620` é a Receita recusando emitir — no smoke de 2026-07-30 veio *"As informações disponíveis
     * na Receita Federal sobre o contribuinte 2.516.372-8 são insuficientes para emitir a certidão
     * pela Internet"*, que é exatamente a semântica do `611` da CND Federal.
     *
     * Sem este override a base não persiste bloco (`erro_participante` = falha técnica) e o card caía
     * no diagnóstico GLOBAL do `620`: *"Bloqueada na origem — normalmente falta uma autorização prévia
     * no portal do próprio órgão"*. Nesta fonte não existe portal para autorizar nada: a orientação
     * mandava o cliente resolver o que não tem solução, depois de pagar R$ 0,26. (A fonte NÃO sumia da
     * tela — o card de falha aparece via `_fontes_erro`; o que estava errado era o texto.)
     *
     * Vira INDETERMINADO com a mensagem ORIGINAL preservada; nunca "Positiva", porque recusa da
     * origem não é afirmação de irregularidade.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'erro_participante') {
            return $this->blocoFiltrado([
                'status' => 'INDETERMINADO',
                'mensagem' => $this->mensagem($raw),
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        return parent::normalizar($raw, $status);
    }

    protected function mapearSucesso(array $data): array
    {
        // `negativa` é o veredito da origem. Ausente (nem true nem false) NÃO vira "Positiva":
        // sem afirmação explícita a certidão fica indeterminada, como manda a regra do 611.
        $negativa = array_key_exists('negativa', $data) ? $data['negativa'] : null;

        return [
            'status' => $negativa === null ? 'INDETERMINADO' : ($negativa ? 'Negativa' : 'Positiva'),
            'nirf' => $data['normalizado_nirf'] ?? ($data['nirf'] ?? null),
            'nome_imovel' => $data['nome_imovel'] ?? null,
            'titular' => $data['nome'] ?? null,
            'documento_titular' => $data['normalizado_cpf']
                ?? ($data['normalizado_cnpj'] ?? ($data['cpf'] ?? ($data['cnpj'] ?? null))),
            'area' => $data['area'] ?? null,
            'municipio' => $data['endereco_municipio'] ?? null,
            'uf' => $data['endereco_uf'] ?? null,
            'valida_ate' => $data['normalizado_validade_data'] ?? ($data['validade_data'] ?? null),
            'emitida_em' => $data['normalizado_consulta_datahora'] ?? ($data['consulta_datahora'] ?? null),
            'comprovante' => $data['consulta_comprovante'] ?? null,
        ];
    }
}
