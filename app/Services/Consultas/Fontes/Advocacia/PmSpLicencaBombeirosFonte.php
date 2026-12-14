<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * Polícia Militar de SP — AVCB/CLCB (licença do Corpo de Bombeiros) por ENDEREÇO.
 *
 * A entrada é o **imóvel**, não a pessoa: `endereco` + `municipio` + `numero`. O endpoint também
 * aceita o número da licença (`avcb`/`clcb`/`taacb`), ramo não implementado — quem tem o número da
 * licença em mão já tem o documento.
 *
 * **Por que isto funciona sem campo novo na tela:** o alvo continua sendo o CNPJ, e o endereço sai da
 * consulta cadastral GRÁTIS (minhareceita) que roda antes no mesmo lote. `ProcessarConsultaJob`
 * injeta `logradouro`/`numero_endereco` no alvo junto com UF e município. Sem cadastro no lote a
 * fonte fica INDISPONÍVEL e não cobra.
 *
 * Contrato do painel InfoSimples (2026-07-30) + formulário da origem inspecionado de graça em
 * `viafacil2.policiamilitar.sp.gov.br/.../pesquisaravcblogradouro.aspx`:
 * - o formulário tem `txtLogradouroPesquisa` (nome do logradouro) e `txtNumero` (número do imóvel),
 *   mais **captcha** — que a InfoSimples resolve. Isso desfaz a ambiguidade do exemplo do painel, que
 *   mostrava `endereco` como string formatada completa e um `numero` de 10 dígitos (placeholder);
 * - `200` em `data[0]`: `endereco`, `numero_licensa` (grafia da origem, com "s"), `tipo_licenca`,
 *   `situacao` ("AVCB Vigente"), `ocupacao`, `bairro`, `complemento`, `municipio`;
 * - `611` e `612` são **billable**. Preço R$ 0,20.
 *
 * Fonte de **DADO**, não certidão: ausência de AVCB não é irregularidade por si — a exigência depende
 * da ocupação e da área do imóvel, que não estão no nosso alcance. O que a fonte entrega é a
 * `situacao` da licença daquele endereço; o juízo de "devia ter e não tem" é do usuário.
 */
class PmSpLicencaBombeirosFonte extends FonteDadosInfoSimples
{
    public function chave(): string
    {
        return 'pm_sp_licenca_bombeiros';
    }

    public function slug(): string
    {
        return 'pm/sp/licenca-bombeiros';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.pm_sp_licenca_bombeiros', 1.00);
    }

    /**
     * `infosimples` (a revenda) ou `bombeiros_sp` (a consulta pública do Via Fácil, R$ 0 + OCR),
     * trocado por `consultas.pm_sp_licenca_bombeiros_provider`. As duas entregam o mesmo envelope.
     */
    public function provider(): string
    {
        return (string) config('consultas.pm_sp_licenca_bombeiros_provider', 'infosimples');
    }

    /** No caminho próprio não há token de revenda a exigir — só a liberação ao público. */
    public function pronta(): bool
    {
        if ($this->provider() === 'bombeiros_sp') {
            return $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    public function params(array $alvo): array
    {
        return [
            'endereco' => $this->logradouro($alvo),
            'municipio' => $this->municipio($alvo),
            'numero' => $this->numero($alvo),
        ];
    }

    /**
     * Nome do logradouro COM o tipo ("AVENIDA PAULISTA") — é o que uma pessoa digitaria no campo de
     * busca da PM. A minhareceita separa `descricao_tipo_de_logradouro` de `logradouro`, e o cadastro
     * já entrega os dois juntos no alvo.
     */
    protected function logradouro(array $alvo): string
    {
        return trim((string) ($alvo['logradouro'] ?? ''));
    }

    /** Município sem a UF: o cadastro entrega "SAO PAULO", o painel ecoa "SAO PAULO / SP". */
    protected function municipio(array $alvo): string
    {
        return trim((string) ($alvo['municipio'] ?? ''));
    }

    protected function numero(array $alvo): string
    {
        return trim((string) ($alvo['numero_endereco'] ?? ''));
    }

    /**
     * Sem endereço completo não chama: `611`/`612` são billable, e endereço pela metade devolve o
     * AVCB de outro imóvel ou nada — as duas coisas custam igual.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->logradouro($alvo) !== ''
            && $this->municipio($alvo) !== ''
            && $this->numero($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O AVCB é consultado pelo ENDEREÇO do imóvel. O endereço completo (logradouro, número '
            .'e município) vem da consulta cadastral, inclua a consulta de cadastro no mesmo lote, '
            .'ou complete o endereço na ficha do alvo.';
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'identificadores' => array_filter([
                // Grafia da origem: `numero_licensa`, com "s". Não corrigir — é a chave real.
                // O VALOR vem com prefixo ("Nº 792146", smoke 2026-07-30) e o card já rotula
                // "Licença nº": sem tirar o prefixo, a linha lê "Licença nº: Nº 792146".
                'numero_licenca' => $this->semPrefixoNumero($data['numero_licensa'] ?? ($data['numero_licenca'] ?? null)),
                'tipo_licenca' => $data['tipo_licenca'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'dados' => array_filter([
                'situacao' => $data['situacao'] ?? null,
                'ocupacao' => $data['ocupacao'] ?? null,
                'endereco' => $this->enderecoDe($data),
            ], fn ($v) => $v !== null && $v !== ''),
            'mensagem' => $this->mensagemDe($data),
        ];
    }

    /** Remove o "Nº"/"N°"/"No." que a origem prefixa ao número da licença. */
    private function semPrefixoNumero(mixed $valor): ?string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }

        $limpo = preg_replace('/^\s*(n[º°o]\.?)\s*/iu', '', $texto);

        return trim((string) $limpo) ?: $texto;
    }

    private function enderecoDe(array $data): ?array
    {
        $endereco = array_filter([
            'endereco' => $data['endereco'] ?? null,
            'complemento' => $data['complemento'] ?? null,
            'bairro' => $data['bairro'] ?? null,
            'municipio' => $data['municipio'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        return $endereco === [] ? null : $endereco;
    }

    private function mensagemDe(array $data): string
    {
        $situacao = trim((string) ($data['situacao'] ?? ''));
        $frase = $situacao === ''
            ? 'A consulta não informou a situação da licença deste endereço.'
            : "Licença do Corpo de Bombeiros neste endereço: {$situacao}.";

        // Licença achada por FAIXA (registrada em outro número da mesma fachada): a frase diz em qual
        // número ela está, para ninguém ler o AVCB como emitido no número que foi pedido.
        $abrangencia = trim((string) ($data['abrangencia'] ?? ''));

        return $abrangencia === '' ? $frase : "{$frase} {$abrangencia}";
    }
}
