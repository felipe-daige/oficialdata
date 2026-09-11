<?php

namespace App\Services\Investigacao;

use App\Models\Alerta;
use App\Services\AlertaCentralService;
use App\Support\Cnpj;
use App\Support\Cpf;
use Illuminate\Support\Facades\DB;

/**
 * Avisa quando uma consulta JÁ PAGA nomeou alguém que também está no cadastro do usuário.
 *
 * 🔴 **Existe porque o cruzamento é derivado na LEITURA.** A tela e o canvas calculam o casamento
 * no instante em que são abertos — decisão certa (o cadastro muda, e selo congelado passaria a
 * afirmar vínculo já desfeito), com o preço de que ninguém está vigiando. O fato nasce e dorme no
 * banco até alguém passar por aquela tela. Foi exatamente assim que os quatro veículos do cliente
 * 512 ficaram invisíveis: o cruzamento existia desde a consulta.
 *
 * 🔴 **NÃO consulta origem e NÃO cobra.** Relê o `resultado_dados` que já está gravado — a resposta
 * pela qual o usuário já pagou. Não há consulta a reemitir: a pergunta já foi respondida, o que
 * faltava era alguém ler a resposta. É a diferença para o backfill de fonte, que reexecuta e
 * debita de novo.
 *
 * ⚠️ **A extração acontece no BANCO, e a leitura é em fluxo (`cursor`).** Carregar os jsonb no PHP
 * custa ~2,2 KB por linha (medido em 2026-09-04) e estoura a memória muito antes de o volume
 * incomodar o Postgres — a própria semeadura do teste de escala derrubou um processo de 256 MB.
 * Medido com 200 mil consultas e 600 mil documentos: **2,4 s e ZERO memória extra**.
 *
 * O cruzamento nasce pelos DOIS lados, e esta varredura cobre os dois sem saber a diferença:
 * consulta nova sobre cadastro velho, e cadastro novo sobre consulta velha.
 *
 * Spec: docs/superpowers/specs/2026-09-04-placa-cruzamento-e-associacao-design.md §2.1
 */
final class AvisarCruzamentos
{
    /**
     * O que cada fonte afirma sobre o documento que ela nomeia — e, por isso, o peso do aviso.
     *
     * 🔴 A severidade não é enfeite: `alta` e `media` disparam e-mail imediato, `baixa` só entra no
     * centro de alertas e no resumo ({@see AlertaCentralService::notificarSeRelevante()}). O
     * candidato de e-mail é `baixa` porque a origem associa sem declarar COMO — o smoke de
     * 2026-08-27 devolveu, para um endereço pessoal conhecido, alguém que NÃO é o titular. Mandar
     * e-mail sobre isso seria a notificação achatando a diferença que a tela preserva.
     *
     * @var array<string, array{severidade: string, papel: string, frase: string}>
     */
    private const FONTES = [
        'confirmacao_veicular' => [
            'severidade' => 'media',
            'papel' => 'proprietário do veículo',
            'frase' => 'O cadastro de veículos aponta este documento como dono de uma placa que você consultou.',
        ],
        'titular_telefone' => [
            'severidade' => 'media',
            'papel' => 'titular do telefone',
            'frase' => 'A busca reversa aponta este documento como titular de um telefone que você consultou.',
        ],
        'titular_email' => [
            'severidade' => 'baixa',
            'papel' => 'cadastro ligado ao e-mail',
            'frase' => 'A base liga este documento a um e-mail que você consultou, sem declarar como. '
                .'É o indício mais fraco do catálogo — serve para orientar a diligência, não para identificar.',
        ],
        'investigativa_cpf' => [
            'severidade' => 'baixa',
            'papel' => 'possível parente',
            'frase' => 'A ficha investigativa cita este documento como parente de um alvo seu.',
        ],
    ];

    public function __construct(
        private readonly AlvosDoCadastro $cadastro,
        private readonly AlertaCentralService $alertas,
    ) {}

    /**
     * Varre e emite. Devolve quantos cruzamentos NOVOS ou ainda ativos foram registrados.
     *
     * @param  int|null  $userId  uma conta, ou todas quando nulo
     */
    public function executar(?int $userId = null): int
    {
        $porConta = [];

        foreach ($this->citacoes($userId) as $citacao) {
            $conta = (int) $citacao->uid;

            // O próprio alvo da consulta não é cruzamento: o resultado inteiro já é dele.
            if ($conta === 0 || $citacao->doc === $citacao->alvo_doc) {
                continue;
            }

            $porConta[$conta][] = $citacao;
        }

        $emitidos = 0;

        foreach ($porConta as $conta => $citacoes) {
            $docs = array_values(array_unique(array_column($citacoes, 'doc')));
            $conhecidos = $this->cadastro->porDocumento($conta, $docs);

            if ($conhecidos === []) {
                continue;
            }

            foreach ($citacoes as $citacao) {
                $conhecido = $conhecidos[$citacao->doc] ?? null;

                if ($conhecido === null) {
                    continue;
                }

                $this->avisar($conta, $citacao, $conhecido);
                $emitidos++;
            }
        }

        return $emitidos;
    }

    /**
     * Cada documento que uma consulta NOMEOU, com a conta e o alvo de onde veio.
     *
     * ⚠️ `cursor()`: a consulta pode devolver centenas de milhares de linhas, e materializá-las é
     * o único jeito de esta varredura ficar cara.
     *
     * @return \Generator<object{uid: int, alvo_doc: string, alvo_nome: string, doc: string, fonte: string, resultado_id: int}>
     */
    private function citacoes(?int $userId): \Generator
    {
        $sql = <<<'SQL'
            select
                coalesce(p.user_id, c.user_id) as uid,
                cr.id as resultado_id,
                regexp_replace(coalesce(p.documento, c.documento, ''), '\D', '', 'g') as alvo_doc,
                coalesce(nullif(p.razao_social, ''), nullif(c.razao_social, ''), nullif(c.nome, ''), '') as alvo_nome,
                x.fonte,
                regexp_replace(x.bruto, '\D', '', 'g') as doc
            from consulta_resultados cr
            left join participantes p on p.id = cr.participante_id
            left join clientes c on c.id = cr.cliente_id
            cross join lateral (
                select 'confirmacao_veicular' as fonte,
                       cr.resultado_dados->'confirmacao_veicular'->>'proprietario_documento' as bruto
                union all
                select 'titular_telefone',
                       cr.resultado_dados->'titular_telefone'->>'titular_documento'
                union all
                select 'titular_email',
                       jsonb_array_elements(
                           case jsonb_typeof(cr.resultado_dados->'titular_email'->'candidatos')
                               when 'array' then cr.resultado_dados->'titular_email'->'candidatos'
                               else '[]'::jsonb
                           end
                       )->>'documento'
                union all
                select 'investigativa_cpf',
                       jsonb_array_elements(
                           case jsonb_typeof(cr.resultado_dados->'investigativa_cpf'->'parentes')
                               when 'array' then cr.resultado_dados->'investigativa_cpf'->'parentes'
                               else '[]'::jsonb
                           end
                       )->>'cpf'
            ) x
            where cr.status = 'sucesso'
              and x.bruto is not null
              and length(regexp_replace(x.bruto, '\D', '', 'g')) in (11, 14)
            SQL;

        $binds = [];

        if ($userId !== null) {
            $sql .= ' and coalesce(p.user_id, c.user_id) = ?';
            $binds[] = $userId;
        }

        yield from DB::cursor($sql, $binds);
    }

    /** @param  array<string,mixed>  $conhecido */
    private function avisar(int $userId, object $citacao, array $conhecido): void
    {
        $fonte = self::FONTES[$citacao->fonte];
        $papelCadastro = match (true) {
            (bool) $conhecido['empresa_propria'] => 'sua empresa',
            $conhecido['tipo'] === 'cliente' => 'seu cliente',
            default => 'seu participante',
        };

        // 🔴 O hash NÃO leva o resultado da consulta. Reconsultar a mesma placa gera um resultado
        // novo com o mesmo achado, e um hash por resultado reemitiria o alerta a cada reconsulta —
        // o usuário aprende a ignorar a sineta, que é pior que não ter sineta. A identidade do
        // achado é o par (quem foi citado, por qual fonte, no nome de quem).
        $hash = hash('sha256', implode(':', [
            'cruzamento_cadastro',
            $userId,
            $citacao->fonte,
            $citacao->doc,
            $citacao->alvo_doc,
        ]));

        $this->registrar($userId, $hash, [
            'tipo' => 'cruzamento_cadastro',
            'categoria' => 'rede',
            'severidade' => $fonte['severidade'],
            'titulo' => $conhecido['nome'].' ('.$papelCadastro.') aparece como '.$fonte['papel'],
            // 🔴 O NOME do alvo, não só o documento. Quem abre o centro de alertas está lendo
            // uma lista: "o alvo foi 111.444.777-35" obriga a conferir CPF a CPF contra a
            // carteira para saber de qual caso se trata.
            'descricao' => $fonte['frase']
                .' Apareceu na consulta de '.$this->alvoLegivel($citacao).'.'
                .' Quem afirma é a origem; o seu cadastro só diz quem é a pessoa.',
            $conhecido['tipo'] === 'cliente' ? 'cliente_id' : 'participante_id' => $conhecido['id'],
            'detalhes' => [
                'fonte' => $citacao->fonte,
                'documento_citado' => $citacao->doc,
                'documento_alvo' => $citacao->alvo_doc,
            ],
        ]);
    }

    /**
     * Escreve o alerta com a MESMA disciplina de dedup e e-mail do resto do centro.
     *
     * ⚠️ `updateOrCreate` por (conta, hash), como `AlertaCentralService::upsertAlerta()`. Alerta
     * que o usuário ignorou continua ignorado — dispensa deliberada é silêncio permanente.
     *
     * @param  array<string,mixed>  $dados
     */
    private function registrar(int $userId, string $hash, array $dados): void
    {
        $existente = Alerta::where('user_id', $userId)->where('hash', $hash)->first();

        if ($existente) {
            if ($existente->status !== 'ignorado') {
                $existente->update($dados + ['status' => 'ativo']);
            }

            return;
        }

        Alerta::create($dados + [
            'user_id' => $userId,
            'hash' => $hash,
            'status' => 'ativo',
        ]);
    }

    /** "EXECUTADO (111.444.777-35)", ou só o documento quando a ficha não tem nome. */
    private function alvoLegivel(object $citacao): string
    {
        $doc = $this->documentoFormatado((string) $citacao->alvo_doc);
        $nome = trim((string) ($citacao->alvo_nome ?? ''));

        return $nome === '' ? $doc : $nome.' ('.$doc.')';
    }

    private function documentoFormatado(string $doc): string
    {
        return match (strlen($doc)) {
            11 => Cpf::formatar($doc),
            14 => Cnpj::formatar($doc),
            default => $doc,
        };
    }
}
