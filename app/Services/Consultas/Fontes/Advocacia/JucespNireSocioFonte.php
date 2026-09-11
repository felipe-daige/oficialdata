<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\Fontes\Concerns\CredencialGovBr;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;
use App\Support\Documento;

/**
 * JUCESP — busca de empresas POR SÓCIO. É o caminho INVERSO da ficha: dado um CPF/CNPJ, devolve em
 * quais empresas paulistas ele consta como sócio ou administrador.
 *
 * É a peça que fecha a árvore de alvos numa diligência. A `jucesp_ficha` vai da empresa para os
 * sócios; esta vai do sócio para as empresas — e é o que revela patrimônio empresarial que o alvo
 * não declarou, incluindo participação em empresa que ele deixou.
 *
 * Contrato do painel InfoSimples, colado em 2026-07-29 — nenhuma chamada externa:
 * - credencial do solicitante, igual à ficha: `login_cpf`+`login_senha` (GOV.BR) ou
 *   `pkcs12_cert`+`pkcs12_pass` (A1);
 * - alvo: `socio_cpf` **ou** `socio_cnpj` **ou** `socio_nome` (o fluxo manda o documento, nunca o
 *   nome — busca nominal produz homônimo, e homônimo em diligência é acusação errada);
 * - `inclui_inativas=1` traz também as empresas inativas;
 * - `200` em `data[0].resultados[]`: `{nire, empresa, municipio, nome, documento}`;
 * - `611` e `612` são **billable**. Preço do exemplo: R$ 0,20.
 *
 * Fonte de **DADO**: participação societária não é veredito. Constar em 5 empresas não é
 * "Positiva" — por isso `FonteDadosInfoSimples` (`status_consulta`), nunca o vocabulário de
 * certidão. O `612` aqui significa "nenhuma empresa encontrada", que é informação, não regularidade.
 */
class JucespNireSocioFonte extends FonteDadosInfoSimples implements FonteComDiagnostico
{
    use CredencialGovBr;

    /** Teto de empresas guardadas por consulta. Sócio profissional de holding passa de 20. */
    private const MAX_EMPRESAS = 100;

    public function chave(): string
    {
        return 'jucesp_nire_socio';
    }

    public function slug(): string
    {
        return 'junta-comercial/sp/nire-socio';
    }

    /**
     * PF e PJ nativos: a origem publica `socio_cpf` E `socio_cnpj`, e o caso de uso principal é
     * justamente o CPF (achar as empresas de uma pessoa). Não usa `tiposPessoaComPfValidado()`,
     * que serviria para uma fonte PJ ganhando ramo PF depois — aqui os dois ramos nascem juntos.
     * O gate de `fontes_publicas_liberadas` continua sendo o que autoriza a venda.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.jucesp_nire_socio', 1.00);
    }

    public function pronta(): bool
    {
        return parent::pronta()
            && $this->validadaParaPublico()
            && $this->temCredencialGovBr();
    }

    /**
     * O documento vai em `socio_cpf`/`socio_cnpj` conforme o tipo — nunca em `socio_nome`. Busca
     * por nome devolve homônimo, e atribuir a empresa de um homônimo ao alvo é pior que não achar
     * nada. Mesma regra das buscas nominais internacionais (OFAC/ONU), que marcam
     * `requer_revisao_manual`.
     */
    public function params(array $alvo): array
    {
        $documento = Documento::normalizar((string) ($alvo['documento'] ?? ''));
        $chave = strtoupper((string) ($alvo['tipo_pessoa'] ?? '')) === 'PF' ? 'socio_cpf' : 'socio_cnpj';

        // 🔴 O documento vai COM MÁSCARA, e isto não é cosmético: é a diferença entre achar e não
        // achar. MEDIDO em 2026-09-09 contra o portal logado (certificado A1, sessão própria), no
        // mesmo campo `txtDocumentoSocio` que a origem preenche por trás:
        //
        //     23004658844      -> "Resultados 0 - 0 de 0"   (nenhuma empresa)
        //     230.046.588-44   -> "Resultados 1 - 4 de 4"   (quatro empresas)
        //
        // O alvo dos dois foi o mesmo homem — sócio com as 20.000 cotas, o capital INTEIRO, da SD
        // STUDENT TRAVEL LTDA (NIRE 35222991134), vínculo certificado pela própria JUCESP na
        // `jucesp_simplificada` minutos antes. Enviar dígitos crus custou 5 `612` BILLABLE em
        // alvos que tinham resposta, e me levou a declarar a fonte quebrada quando o defeito era
        // a grafia do parâmetro — exatamente o risco que o README do provedor descreve.
        //
        // Por isso `Documento::formatar()` e não `normalizar()`: a normalização é a nossa
        // convenção interna de armazenamento, e o que a ORIGEM lê é a máscara.
        return [
            $chave => Documento::formatar($documento) ?? $documento,
            // Empresa que o alvo DEIXOU é justamente o que interessa numa diligência (patrimônio
            // transferido, fraude à execução). Excluí-las por padrão esconderia o histórico.
            'inclui_inativas' => config('advocacia.jucesp.inclui_inativas', true) ? '1' : '0',
        ] + $this->credencialGovBr();
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // Mesma semântica da ficha: 620 de primeira autorização é estado acionável, não falha.
        if ($status === 'erro_participante' && $this->ehAutorizacaoPendente($raw)) {
            return $this->bloco([
                'status_consulta' => 'AUTORIZACAO_PENDENTE',
                'mensagem' => 'Autorize uma vez o acesso a este serviço no GOV.BR e refaça a consulta.',
                'url_autorizacao' => $this->urlAutorizacao($raw),
                'detalhe_origem' => $this->mensagem($raw),
            ]);
        }

        return parent::normalizar($raw, $status);
    }

    protected function mapearSucesso(array $data): array
    {
        $empresas = $this->empresas($data);

        return [
            'dados' => array_filter([
                'total_empresas' => $empresas === [] ? null : count($empresas),
                'inclui_inativas' => (bool) config('advocacia.jucesp.inclui_inativas', true),
            ], fn ($v) => $v !== null),
            // Cada linha é um ALVO em potencial (a empresa) — é o que faz esta fonte abrir a árvore.
            'empresas' => $empresas,
            'mensagem' => $empresas === []
                ? 'Nenhuma empresa encontrada na JUCESP para este documento.'
                : 'Consta em '.count($empresas).' empresa(s) registrada(s) na JUCESP.',
        ];
    }

    /**
     * Relação de empresas, deduplicada. A origem repete a linha quando a pessoa acumula cargos na
     * mesma empresa (o exemplo do painel traz 3 entradas idênticas) — contar isso como 3 empresas
     * inflaria o número que o card exibe.
     *
     * @return list<array<string,mixed>>
     */
    private function empresas(array $data): array
    {
        $brutos = is_array($data['resultados'] ?? null) ? $data['resultados'] : [];

        $empresas = [];
        foreach ($brutos as $bruto) {
            if (! is_array($bruto)) {
                continue;
            }

            $linha = array_filter([
                'nire' => $bruto['nire'] ?? null,
                'empresa' => $bruto['empresa'] ?? null,
                'municipio' => $bruto['municipio'] ?? null,
                // `nome`/`documento` são do SÓCIO (o próprio alvo), não da empresa: servem para
                // conferir que a origem casou o documento certo, então ficam.
                'nome' => $bruto['nome'] ?? null,
                'documento' => $bruto['documento'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            if ($linha === []) {
                continue;
            }

            $identidade = implode('|', [
                $linha['nire'] ?? '',
                $linha['empresa'] ?? '',
                $linha['documento'] ?? '',
            ]);
            $empresas[$identidade] = $linha;
        }

        return array_slice(array_values($empresas), 0, self::MAX_EMPRESAS);
    }
}
