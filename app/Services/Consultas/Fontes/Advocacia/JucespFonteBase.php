<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\Fontes\Concerns\CredencialGovBr;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * Base das fontes de FICHA da JUCESP (`jucesponline.sp.gov.br`) — `junta-comercial/sp/ficha` e
 * `junta-comercial/sp/completa`. As duas têm o MESMO contrato de entrada e o mesmo núcleo de
 * resposta; a completa acrescenta o histórico de arquivamentos e os procuradores.
 *
 * Existe para não duplicar a **allowlist LGPD**: o payload da JUCESP traz `cutis` (cor da pele, dado
 * sensível — LGPD art. 5º II) em cada registro de pessoa, e uma segunda classe com a sua própria
 * cópia da allowlist é a maneira mais fácil de vazar o campo justamente na fonte nova. Um único
 * ponto de filtragem, herdado.
 *
 * Fonte de **DADO**, não certidão: quadro societário não tem veredito. Ausência de registro não é
 * regularidade e presença de sócio não é pendência — por isso `FonteDadosInfoSimples`
 * (`status_consulta`).
 *
 * Contrato comum (painel InfoSimples):
 * - **exige credencial do SOLICITANTE**: `login_cpf` + `login_senha` (GOV.BR) **ou** `pkcs12_cert` +
 *   `pkcs12_pass` (certificado A1). Roda hoje com a credencial de SISTEMA, igual a `sigef_parcelas`;
 *   quando a custódia de A1 por usuário existir, a trait passa a devolver o cert e nada aqui muda.
 * - alvo: `cnpj` **ou** `nire` **ou** `name`. O fluxo manda `cnpj`, ou `nire` quando o usuário o
 *   escolhe (a 2ª chamada explícita).
 * - `611` e `612` são **billable** nas duas.
 */
abstract class JucespFonteBase extends FonteDadosInfoSimples implements FonteComDiagnostico
{
    use CredencialGovBr;

    /**
     * Campos da pessoa (sócio, administrador, procurador) que a diligência usa. Allowlist, não
     * blocklist: campo novo que a origem inventar fica de fora até alguém decidir que serve.
     *
     * FORA de propósito: `cutis` (origem racial — sensível e inútil aqui), `texto` (cláusula bruta,
     * reintroduz o sensível em prosa), `documento` (duplica rg_rne/cpf sem dizer qual é).
     */
    protected const CAMPOS_PARTICIPANTE = [
        'nome',
        'cpf',
        'cnpj',
        'nire',
        'nacionalidade',
        'situacao',
        'assina',
        'endereco',
        'rg_rne',
    ];

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta()
            && $this->validadaParaPublico()
            && $this->temCredencialGovBr();
    }

    /**
     * NIRE tem PRECEDÊNCIA sobre o CNPJ quando o usuário o informa. Consultar por CNPJ é BUSCA (o
     * smoke provou: devolve a relação de empresas do termo, sem ficha); o NIRE endereça UMA empresa,
     * que é o que a ficha precisa.
     *
     * O fluxo do produto fica em 2 chamadas EXPLÍCITAS, como a paginação sob demanda: a 1ª (CNPJ)
     * devolve os NIREs encontrados, a 2ª (NIRE) traz a ficha. Nunca fan-out automático — cada
     * chamada é paga.
     */
    public function params(array $alvo): array
    {
        $nire = preg_replace('/\D/', '', (string) ($alvo['nire'] ?? ''));

        if ($nire !== '') {
            return ['nire' => $nire] + $this->credencialGovBr();
        }

        return parent::params($alvo) + $this->credencialGovBr();
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // Mesma semântica do GOV.BR: o 620 de primeira autorização é acionável pelo usuário, não
        // falha. Aqui o vocabulário é `status_consulta` (fonte de dado), não `status`.
        if ($status === 'erro_participante' && $this->ehAutorizacaoPendente($raw)) {
            return $this->bloco([
                'status_consulta' => 'AUTORIZACAO_PENDENTE',
                'mensagem' => 'Autorize uma vez o acesso a este serviço no GOV.BR e refaça a consulta.',
                'url_autorizacao' => $this->urlAutorizacao($raw),
                'detalhe_origem' => $this->mensagem($raw),
            ]);
        }

        if ($status !== 'sucesso') {
            return parent::normalizar($raw, $status);
        }

        // ⚠️ `data` traz N ENTRADAS: consultar por CNPJ é uma BUSCA no acervo da JUCESP, e cada
        // entrada é uma empresa encontrada (a Telefônica devolveu 2 — a S.A. e uma razão adicional).
        // Ler só `data[0]`, como fazem os outros normalizadores, esconderia as demais. Confirmado no
        // smoke de 2026-07-29.
        $entradas = array_values(array_filter((array) ($raw['data'] ?? []), 'is_array'));
        $primeira = $entradas[0] ?? [];

        // O veredito de "não veio ficha" mora AQUI e não em `mapearSucesso()`: a base grava
        // `status_consulta = 'SUCESSO'` depois de chamar o mapeador, sobrescrevendo o que ele diga.
        $bloco = $this->temFicha($primeira)
            ? parent::normalizar($raw, $status)
            : $this->bloco($this->semFicha($primeira, $raw));

        // Demais empresas do resultado da busca. A primeira já virou o bloco principal.
        $outras = [];
        foreach (array_slice($entradas, 1) as $entrada) {
            $identificacao = array_filter([
                'nire' => $entrada['nire'] ?? null,
                'nome' => $entrada['nome'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            if ($identificacao !== []) {
                $outras[] = $identificacao;
            }
        }

        if ($outras !== []) {
            $bloco[$this->chave()]['outras_empresas'] = $outras;
            $bloco[$this->chave()]['total_encontradas'] = count($entradas);
        }

        return $bloco;
    }

    /**
     * Núcleo da ficha, comum às duas fontes. A completa acrescenta blocos em cima disto.
     *
     * @return array<string,mixed>
     */
    protected function mapearFicha(array $data): array
    {
        $empresa = is_array($data['empresa'] ?? null) ? $data['empresa'] : [];
        $endereco = is_array($data['endereco'] ?? null) ? $data['endereco'] : [];

        return [
            'identificadores' => array_filter([
                'nome' => $data['nome'] ?? null,
                // A origem devolve NIRE em dois lugares e eles DIVERGEM no exemplo do painel
                // (`35111111111` na raiz, `11111111111` em empresa) — o da raiz é o da ficha.
                'nire' => $data['nire'] ?? ($empresa['nire'] ?? null),
                'nire_empresa' => $empresa['nire'] ?? null,
                'cnpj' => $empresa['cnpj'] ?? null,
                'inscricao_estadual' => $empresa['inscricao_estadual'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'dados' => array_filter([
                'tipo_societario' => $this->tipoSocietario($empresa['tipo'] ?? null),
                'objeto_social' => $data['objeto_social'] ?? null,
                'data_constituicao' => $empresa['data_constituicao'] ?? null,
                'inicio_atividades' => $empresa['inicio_atividades'] ?? null,
                'capital' => $this->capital($data['capital'] ?? null),
                'endereco' => $endereco === [] ? null : array_filter($endereco, fn ($v) => $v !== '' && $v !== null),
                'total_participantes' => $this->participantes($data) === [] ? null : count($this->participantes($data)),
            ], fn ($v) => $v !== null && $v !== '' && $v !== []),
            'participantes' => $this->participantes($data),
            'documentos' => array_filter([
                // Só reporta a flag quando a origem REALMENTE a manda. `?? false` transformava
                // ausência do campo em "a JUCESP disse que não emitiu" — ausência não é resposta.
                'ficha_emitida' => array_key_exists('ficha_emitida', $data)
                    ? (bool) $data['ficha_emitida']
                    : null,
                'autenticidade' => $data['autenticidade'] ?? null,
                'autenticidade_datahora' => $data['normalizado_autenticidade_datahora']
                    ?? ($data['autenticidade_datahora'] ?? null),
            ], fn ($v) => $v !== null && $v !== ''),
        ];
    }

    /**
     * Tipo societário, com um guard contra o RÓTULO vazando no lugar do valor: o smoke da ficha
     * COMPLETA (2026-07-30) devolveu `empresa.tipo = "TIPO"`, que é o cabeçalho da coluna no HTML da
     * Junta, não o tipo da empresa (a ficha simples do MESMO alvo trouxe "SOCIEDADE LIMITADA").
     * Exibir "Tipo societário: TIPO" num card pago é pior que não exibir nada.
     *
     * Guard estreito de propósito — só o texto que é exatamente o nome do próprio campo. Nada de
     * heurística sobre valores plausíveis.
     */
    private function tipoSocietario(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' || strcasecmp($texto, 'TIPO') === 0 ? null : $texto;
    }

    /**
     * A JUCESP identifica a empresa mas RECUSA emitir a ficha quando os documentos dela estão "em
     * fase de cadastramento" (não digitalizados na Junta) — visto no smoke de 2026-07-29, e não com
     * uma empresa obscura: a **Telefônica Brasil**. Nesse caso `data[0]` vem só com `nire`/`nome`.
     *
     * Devolver SUCESSO seria dizer que a consulta produziu o quadro societário que o cliente pagou
     * para ver. Não produziu: é INDETERMINADO com o que se conseguiu identificar. A razão da recusa
     * aparece no comprovante (HTML), não no JSON — por isso a mensagem não afirma o motivo como
     * certeza, e aponta para a evidência.
     *
     * @return array<string,mixed>
     */
    protected function semFicha(array $primeira, array $raw): array
    {
        return [
            'status_consulta' => 'INDETERMINADO',
            'identificadores' => array_filter([
                'nome' => $primeira['nome'] ?? null,
                'nire' => $primeira['nire'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'mensagem' => 'A JUCESP localizou a empresa mas não emitiu a ficha cadastral — '
                .'costuma ser empresa com documentos em fase de cadastramento na Junta. O '
                .'comprovante mostra a resposta da origem.',
            'consultado_em' => $raw['header']['requested_at'] ?? null,
            'comprovante' => $this->comprovanteDe($raw),
        ];
    }

    /**
     * A ficha veio de fato? `nire`+`nome` sozinhos são o resultado da BUSCA, não a ficha — foi o que
     * o smoke devolveu. Exige pelo menos um campo que só existe na ficha emitida.
     */
    protected function temFicha(array $data): bool
    {
        foreach ($this->camposDeFicha() as $campo) {
            $valor = $data[$campo] ?? null;
            if (is_array($valor) ? $valor !== [] : (is_string($valor) ? trim($valor) !== '' : $valor !== null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Campos que só existem quando a ficha foi emitida de verdade. A completa amplia a lista com o
     * que é exclusivo dela (arquivamentos), porque ficha sem quadro societário mas COM histórico
     * ainda é entrega.
     *
     * @return list<string>
     */
    protected function camposDeFicha(): array
    {
        return ['empresa', 'endereco', 'capital', 'participantes', 'objeto_social', 'autenticidade'];
    }

    /**
     * Pessoas de um registro (`participantes`, `procuradores`) reduzidas à allowlist.
     * `campos_extraidos` é onde a origem coloca o dado estruturado; o irmão `texto` é a mesma coisa
     * em prosa e fica fora (ver docblock da classe).
     *
     * @return list<array<string,mixed>>
     */
    protected function pessoas(array $data, string $campo): array
    {
        $brutos = is_array($data[$campo] ?? null) ? $data[$campo] : [];

        $pessoas = [];
        foreach ($brutos as $bruto) {
            $pessoa = $this->pessoa($bruto);

            if ($pessoa !== []) {
                $pessoas[] = $pessoa;
            }
        }

        return $pessoas;
    }

    /**
     * @return list<array<string,mixed>>
     */
    protected function participantes(array $data): array
    {
        return $this->pessoas($data, 'participantes');
    }

    /**
     * Uma pessoa filtrada pela allowlist. Usada tanto na relação de sócios/procuradores quanto
     * DENTRO dos eventos de arquivamento da ficha completa — é o mesmo shape (`campos_extraidos`),
     * e por isso o mesmo filtro.
     *
     * @return array<string,mixed>
     */
    protected function pessoa(mixed $bruto): array
    {
        $campos = is_array($bruto['campos_extraidos'] ?? null)
            ? $bruto['campos_extraidos']
            : (is_array($bruto) ? $bruto : []);

        $pessoa = array_filter(
            array_intersect_key($campos, array_flip(static::CAMPOS_PARTICIPANTE)),
            fn ($v) => $v !== null && $v !== '',
        );

        $participacao = $this->capital($campos['participacao'] ?? null);
        if ($participacao !== null) {
            $pessoa['participacao'] = $participacao;
        }

        return $pessoa;
    }

    /**
     * `capital` e `participacao` têm o mesmo shape {texto, moeda, valor, normalizado_valor}. Guarda
     * o valor NUMÉRICO (a origem já normaliza) e a moeda; `texto` é a cláusula em prosa e fica fora.
     * Valor `"403,00."` do exemplo mostra que a string vem suja — usar o normalizado é o certo.
     *
     * @return array<string,mixed>|null
     */
    protected function capital(mixed $bruto): ?array
    {
        if (! is_array($bruto)) {
            return null;
        }

        $valor = $bruto['normalizado_valor'] ?? null;
        $out = array_filter([
            'valor' => is_numeric($valor) ? (float) $valor : null,
            'moeda' => $bruto['moeda'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        return $out === [] ? null : $out;
    }
}
