<?php

namespace App\Models;

use App\Services\Investigacao\AcervoInvestigativo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Processo judicial no acervo do usuário. Entidade que persiste entre consultas e acumula
 * histórico — diferente de `ConsultaResultado`, que é o evento de uma consulta.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md
 */
class Processo extends Model
{
    use HasFactory;

    protected $table = 'processos';

    protected $fillable = [
        'user_id', 'participante_id', 'cliente_id',
        'numero_cnj', 'numero_formatado', 'tribunal', 'grau', 'fonte_chave',
        'classe', 'assunto', 'area', 'foro', 'vara', 'juiz', 'valor_acao', 'polos', 'extras',
        'numeros_alternativos', 'numeros_busca',
        'distribuicao_em', 'primeira_vez_em', 'ultima_vez_visto_em', 'ultima_verificacao_em',
        'visto_em',
        'possivel_lacuna', 'lacuna_de', 'lacuna_ate', 'ativo', 'eproc_chave',
        'monitorado', 'monitorado_desde', 'monitorado_ate', 'frequencia_dias', 'frequencia_escolhida',
        'proxima_varredura_em', 'cobrado_ate', 'monitoramento_pausado_motivo',
        'arquivado_em', 'excluido_em',
    ];

    protected $casts = [
        'polos' => 'array',
        'extras' => 'array',
        'numeros_alternativos' => 'array',
        'valor_acao' => 'decimal:2',
        'grau' => 'integer',
        'distribuicao_em' => 'datetime',
        'primeira_vez_em' => 'datetime',
        'ultima_vez_visto_em' => 'datetime',
        'ultima_verificacao_em' => 'datetime',
        // Última abertura da tela pelo usuário. Não confundir com `ultima_vez_visto_em`, que é a
        // última vez que a FONTE devolveu o processo. Um é leitura humana, o outro é varredura.
        'visto_em' => 'datetime',
        'lacuna_de' => 'date',
        'lacuna_ate' => 'date',
        'possivel_lacuna' => 'boolean',
        // 🔴 Credencial: abre o processo INTEIRO na consulta pública do eproc para quem a tiver.
        // `encrypted` para que um dump do banco não seja um molho de chaves de processo alheio.
        'eproc_chave' => 'encrypted',
        'ativo' => 'boolean',
        'monitorado' => 'boolean',
        'monitorado_desde' => 'datetime',
        'monitorado_ate' => 'datetime',
        'frequencia_dias' => 'integer',
        'frequencia_escolhida' => 'integer',
        'proxima_varredura_em' => 'datetime',
        'cobrado_ate' => 'datetime',
        // Verificação já paga e ainda não lida (lote colado de CNJ). Fora do `$fillable` de
        // propósito: só `VarrerLoteMonitoradoJob::marcarPrepago` grava e só a cobrança consome.
        'prepago_valor' => 'decimal:2',
        'prepago_mensalidade' => 'boolean',
        'arquivado_em' => 'datetime',
        'excluido_em' => 'datetime',
    ];

    /**
     * 🔴 Processo ARQUIVADO some de toda leitura por padrão.
     *
     * Arquivar é o que acontece quando o cadastro dono (cliente/participante) é excluído: o
     * processo perde a pasta em que era lido, mas NÃO é apagado. O scope global é o que faz a
     * dormência valer nos ~15 pontos que consultam o acervo sem que cada um repita a regra —
     * incluindo, de graça, os dois que importam mais: a fila da varredura e a da cobrança, que
     * param de gastar dinheiro do cliente num processo que ninguém mais lê.
     *
     * Quem precisa enxergar o arquivado pede explicitamente com `comArquivados()`: a tela de
     * detalhe (link antigo não pode virar 404) e a persistência da varredura, que tem de
     * ENCONTRAR a linha dormente para ressuscitá-la em vez de colidir na unique
     * `(user_id, numero_cnj)` — ver `PersistenciaProcessos::gravarUm`.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('arquivado', function ($query) {
            $query->whereNull($query->getModel()->qualifyColumn('arquivado_em'));
        });

        // Processo achado SÓ PELO NOME na lista de distribuição do eproc do TJSP: confere na ficha
        // (documento mascarado) antes de alguém confiar nele — homônimo sai do acervo.
        static::created(function (Processo $processo) {
            if ((((array) $processo->extras)['correspondencia'] ?? null) === 'nome'
                && ! isset(((array) $processo->extras)['descoberta_execucao_id'])) {
                \App\Jobs\ConferirProcessoDistribuicaoJob::dispatch($processo->id)->afterCommit();
            }
        });

        // A pessoa ligada ao processo ganha ficha no Estúdio, venha o vínculo da consulta, da tela,
        // da OAB ou do monitoramento por número.
        static::created(fn (Processo $processo) => $processo->registrarFichaDaParte());
        static::updated(function (Processo $processo) {
            if ($processo->wasChanged(['participante_id', 'cliente_id'])) {
                $processo->registrarFichaDaParte();
            }
        });

        // Quem ativou o monitoramento, para a trilha admin: a requisição do membro roda como dono.
        static::saved(function (Processo $processo) {
            if ($processo->monitorado && ($processo->wasRecentlyCreated || $processo->wasChanged('monitorado'))) {
                \App\Support\Trilha\AutoriaMonitoramento::registrar($processo);
            }
        });
    }

    /**
     * Ficha da parte pelo `AcervoInvestigativo`, depois do commit e numa transação própria: falha
     * vai para o log e nunca desfaz a gravação do processo.
     */
    private function registrarFichaDaParte(): void
    {
        if ($this->excluido_em !== null || ($this->participante_id === null && $this->cliente_id === null)) {
            return;
        }
        DB::afterCommit(function () {
            try {
                DB::transaction(fn () => app(AcervoInvestigativo::class)->registrarParteDoProcesso($this));
            } catch (\Throwable $e) {
                Log::warning('processos.ficha.nao_registrada', ['processo_id' => $this->id, 'erro' => $e->getMessage()]);
            }
        });
    }

    /** Inclui os dormentes (detalhe, varredura, filtro explícito do acervo). */
    public function scopeComArquivados($query)
    {
        return $query->withoutGlobalScope('arquivado');
    }

    /** Só os dormentes — o filtro "arquivados" do acervo. */
    public function scopeSomenteArquivados($query)
    {
        return $query->withoutGlobalScope('arquivado')->whereNotNull($this->qualifyColumn('arquivado_em'));
    }

    /**
     * Adormece o processo: sai do acervo, sai da fila de varredura e PARA DE COBRAR.
     *
     * `monitorado = false` é parte do ato, não um efeito colateral: sem isso o scheduler
     * continuaria varrendo (e debitando) um processo que o usuário não vê mais em lugar nenhum —
     * cobrança sem tela é a pior forma de cobrar.
     */
    public function arquivar(): void
    {
        $this->forceFill([
            'arquivado_em' => now(),
            'monitorado' => false,
            'proxima_varredura_em' => null,
        ])->save();
    }

    /**
     * Teto da cadência adaptativa, em dias.
     *
     * 4 e não 7 porque o corpus mede: as 5 movimentações da janela cobrem menos de 7 dias em 11%
     * dos processos. Processo dormente aguenta muito mais, mas dormente acorda — e quando acorda
     * queima as 5 vagas em 2 dias.
     */
    public const FREQUENCIA_MAX_DIAS = 4;

    /**
     * Preço de venda por VARREDURA de um processo. Decidido em 2026-08-18.
     *
     * Fallback da constante de config (`monitoramento_processos.preco.por_varredura`), que é quem
     * manda — ver `PrecoMonitoramento`. Substituiu a mensalidade regressiva de R$ 15/14/13/12 por
     * processo/mês, que não era comparável com número nenhum em tela e obrigava o cliente a
     * apostar um mês inteiro para descobrir o preço.
     *
     * ⚠️ A justificativa original citava um concorrente que cobraria "R$ 0,80 por processo
     * verificado". Isso estava errado: o R$ 0,80 é por processo/MÊS com atualização diária
     * inclusa (tabela de API da Judit). A unidade por verificação foi mantida assim mesmo em
     * 2026-08-19 — ver o levantamento de mercado no cabeçalho de
     * `config/monitoramento_processos.php`.
     */
    public const PRECO_VARREDURA = 0.60;

    /**
     * Períodos que o cliente pode escolher, com o RISCO MEDIDO de cada um.
     *
     * O risco não é estimativa: vem do corpus de 147 processos com a janela cheia (smoke pago de
     * 2026-07-31) e é a fração cujas 5 últimas movimentações cobrem MENOS que o período — ou seja,
     * onde a janela pode estourar entre duas varreduras e movimentação se perder.
     *
     * ⚠️ **Quinzenal (25%) e mensal (38%) foram REMOVIDOS em 2026-07-31, e continuam fora.** O
     * argumento original caiu com o preço por varredura (2026-08-18): antes o valor era o mesmo em
     * qualquer período e um intervalo longo trocava risco por NADA; hoje semanal custa 1/7 do
     * diário, então a economia existe de verdade.
     *
     * O que mantém a remoção de pé é o outro motivo, que não dependia do preço: o dano não é
     * proporcional ao percentual. O cliente não sente "38%", sente uma intimação perdida num caso
     * específico. Oferecer a opção e se defender com nota de rodapé não é escolha informada, é
     * armadilha — e agora seria pior, porque o desconto daria a ela cara de boa ideia.
     *
     * Monitoramento barato de processo dormente já existe, e não é um `<select>`: é a cadência
     * adaptativa (`MonitorarProcessoService::agendarProxima`), que afrouxa sozinha até
     * `FREQUENCIA_MAX_DIAS` quando nada se move e aperta de volta na primeira movimentação. Com o
     * preço por varredura essa economia passou a ser do CLIENTE.
     */
    public const PERIODOS = [
        1 => ['label' => 'Diário', 'risco' => 1, 'recomendado' => true],
        2 => ['label' => 'A cada 2 dias', 'risco' => 3, 'recomendado' => false],
        3 => ['label' => 'A cada 3 dias', 'risco' => 5, 'recomendado' => false],
        7 => ['label' => 'Semanal', 'risco' => 11, 'recomendado' => false],
    ];

    /** Período válido (um dos de PERIODOS), ou null para o modo automático. */
    public static function periodoValido(mixed $dias): ?int
    {
        $dias = is_numeric($dias) ? (int) $dias : null;

        return $dias !== null && isset(self::PERIODOS[$dias]) ? $dias : null;
    }

    /**
     * True quando o cliente fixou o período e o backoff automático não deve mexer.
     *
     * Exige que o valor salvo AINDA seja uma opção válida: quando uma faixa é retirada do catálogo
     * (quinzenal e mensal saíram em 2026-07-31), quem a tinha escolhido volta ao automático em vez
     * de ficar preso a um período que o produto não oferece mais — e que era justamente o de maior
     * risco. Degradar para o modo seguro é a única saída aceitável aqui.
     */
    public function periodoFixadoPeloCliente(): bool
    {
        return self::periodoValido($this->frequencia_escolhida) !== null;
    }

    /**
     * Só os dígitos do número CNJ — chave natural do processo dentro do usuário.
     *
     * O número chega das duas formas (a origem devolve formatado, o usuário digita como quiser),
     * e comparar formatado contra não-formatado criaria processo duplicado no acervo.
     */
    public static function normalizarNumero(?string $numero): string
    {
        return preg_replace('/\D/', '', (string) $numero) ?? '';
    }

    /**
     * Segmento `J.TR` do número CNJ — `NNNNNNN-DD.AAAA.J.TR.OOOO`.
     *
     * É o que o TribunalRouter usa para achar a Fonte que atende o processo. Devolve null quando
     * o número não tem os 20 dígitos do padrão CNJ (processo antigo, numeração local).
     */
    public static function tribunalDoNumero(?string $numero): ?string
    {
        $d = self::normalizarNumero($numero);

        if (strlen($d) !== 20) {
            return null;
        }

        // posições: 0-6 sequencial | 7-8 DV | 9-12 ano | 13 segmento J | 14-15 tribunal TR
        return $d[13].'.'.substr($d, 14, 2);
    }

    /**
     * Grau que o NÚMERO afirma, ou null quando ele não diz. Origem `OOOO = 0000` é competência
     * originária do tribunal (Res. CNJ 65/2008), portanto 2º grau. Os demais números não carregam
     * grau: recurso mantém a numeração da vara.
     */
    public static function grauDoNumero(?string $numero): ?int
    {
        $d = self::normalizarNumero($numero);

        return strlen($d) === 20 && substr($d, 16, 4) === '0000' ? 2 : null;
    }

    /** Aplica a máscara CNJ a um número só-dígitos. */
    public static function formatarNumero(?string $numero): ?string
    {
        $d = self::normalizarNumero($numero);

        if (strlen($d) !== 20) {
            return $numero ?: null;
        }

        return sprintf(
            '%s-%s.%s.%s.%s.%s',
            substr($d, 0, 7), substr($d, 7, 2), substr($d, 9, 4),
            $d[13], substr($d, 14, 2), substr($d, 16, 4),
        );
    }

    /**
     * Numerações alternativas com o tribunal de origem de cada uma.
     *
     * Nem toda numeração antiga é do MESMO tribunal: o corpus tem processo do TJSP cujo
     * `outros_numeros` traz um número do TJPR — feito que migrou de competência ou que tramitou
     * lá antes. Exibir os dois lado a lado como se fossem a mesma vara faz o advogado procurar
     * andamento onde ele não vai existir.
     *
     * Só o segmento `J.TR` distingue: número sem os 20 dígitos do padrão CNJ (a numeração local
     * pré-2010, que é a maioria) não tem tribunal observável e sai sem marca — dizer "outro
     * tribunal" sobre o que não se sabe seria pior que calar.
     *
     * @return list<array{numero:string,segmento:?string,sigla:?string,outro_tribunal:bool}>
     */
    public function numerosAlternativosDetalhados(): array
    {
        return array_map(function (string $numero) {
            $segmento = self::tribunalDoNumero($numero);
            $outro = $segmento !== null && $this->tribunal !== null && $segmento !== $this->tribunal;

            return [
                'numero' => $numero,
                'segmento' => $segmento,
                'sigla' => $outro ? \App\Support\Monitoramento\TribunalCnj::sigla($segmento) : null,
                'outro_tribunal' => $outro,
            ];
        }, array_values($this->numeros_alternativos ?? []));
    }

    /**
     * Memo de `lidoDeCarona()`. Propriedade DECLARADA de propósito: atributo mágico do Eloquent
     * passaria por `__get`/`__set` e cairia na resolução de coluna/relação, onde `??=` não guarda
     * nada — o memo silenciosamente não memoizaria.
     */
    private ?bool $memoCarona = null;

    /**
     * Quando, no dia pedido, este processo vence para a varredura (fila de 2026-10-01).
     *
     * 03:00 de São Paulo + um deslocamento ESTÁVEL por `id` numa janela de 3 h. Antes todo processo
     * vencia às 06:00 UTC e o dia inteiro caía num tick só do scheduler. Às 03h o tribunal já
     * fechou o dia anterior e o DJEN do dia ainda não saiu — o que a manhã do cliente precisa.
     * Devolve em UTC, a convenção dos timestamps persistidos.
     * Spec: docs/produtos/monitoramento-processos/fila-varredura.md §4.
     */
    public function momentoDaVarredura(\Carbon\CarbonInterface $dia): \Carbon\CarbonImmutable
    {
        $deslocamento = ((int) $this->id * 37) % 180;

        return \Carbon\CarbonImmutable::parse($dia)
            ->setTimezone('America/Sao_Paulo')
            ->startOfDay()
            ->addHours(3)
            ->addMinutes($deslocamento)
            ->utc();
    }

    /**
     * Chave da chamada que cobre este processo na varredura: `(usuário, parte, tribunal, grau)`.
     *
     * Fonte ÚNICA do agrupamento — `VarreduraProcessos::agrupar()` monta os lotes por ela e
     * `lidoDeCarona()` a usa para responder quem mais entra na mesma chamada. Divergir entre os
     * dois faria a tela declarar cobertura que a varredura não pratica (ou o contrário).
     *
     * Processo sem parte fica sozinho: sem documento a consulta é pelo número, e ela cobre um só.
     */
    public function chaveDeVarredura(): string
    {
        $parte = $this->participante_id
            ? "p{$this->participante_id}"
            : ($this->cliente_id ? "c{$this->cliente_id}" : "avulso{$this->id}");

        // Tribunal entra porque a fonte é por tribunal: mesma parte em dois tribunais são duas
        // chamadas, inevitavelmente.
        //
        // GRAU entra pelo mesmo motivo, e faltava: `TribunalRouter::resolver()` escolhe a Fonte
        // por `grausAtendidos()` e cada uma tem slug fixo (`tribunal/tjsp/primeiro-grau`). Num
        // grupo misto o grau do PRIMEIRO processo escolhia a fonte de todos, então o de 2º grau
        // nunca aparecia na resposta, caía no fallback por número — e era reconsultado ali no
        // acervo ERRADO, com o slug de 1º grau. Resultado: uma chamada paga por varredura que não
        // podia achar nada, para sempre, num processo cuja cobertura o cliente pagou.
        // Processo que MIGROU de sistema (2026-10-01) é lido sozinho, pelo número: a relação por
        // documento do e-SAJ ainda o devolve, mas com a trilha congelada. Ver `MigracaoDeSistema`.
        if (isset(((array) $this->extras)['migrado_para'])) {
            $parte = "migrado{$this->id}";
        }

        // SISTEMA entra onde o tribunal tem dois (TJAC/TJMS: e-SAJ e eproc, 2026-10-01), pelo mesmo
        // motivo do grau: a fonte do PRIMEIRO decidiria a de todos, e o processo do outro sistema
        // cairia no fallback por número no acervo errado. Só ganha sufixo quem o roteador manda a
        // uma fonte `FonteReconheceNumero` — a chave dos demais tribunais não muda.
        $origem = (($this->extras ?? [])['sistema_origem'] ?? null) === 'projudi' ? 'projudi' : null;
        $fonte = app(\App\Services\Monitoramento\TribunalRouter::class)->resolver($this->numero_cnj, $this->grau, $origem);
        $sistema = $fonte instanceof \App\Services\Consultas\Contracts\FonteReconheceNumero ? '|'.$fonte->sistema() : '';

        return "{$this->user_id}|{$parte}|{$this->tribunal}|g{$this->grau}{$sistema}";
    }

    /**
     * Este instante de DETECÇÃO caiu fora de toda cobertura que o usuário já pagou?
     *
     * As janelas pagas deste processo são duas, e as duas são bordas da mesma fronteira comercial:
     *
     *  - a **descoberta** (`primeira_vez_em` + tolerância) — o que veio na busca foi entregue por
     *    ela, que já foi paga;
     *  - a **última assinatura** (`monitorado_ate`) — o que chegou com o monitoramento de pé foi
     *    comprado e já foi EXIBIDO.
     *
     * Mora aqui porque a janela é do PROCESSO, não do evento: movimentação e alteração cadastral
     * fazem a mesma pergunta, e antes cada uma carregava sua cópia da conta. O espelho em SQL é
     * `ProcessoMovimentacao::scopeForaDaCobertura()` (mais o trecho cru do `AcervoAgrupado`, que
     * agrupa por parte e não passa pelo scope) — mudança de regra tem de tocar os três.
     *
     * Não olha `monitorado`: enquanto a assinatura está de pé nada trava, e isso é decisão do
     * chamador.
     */
    /**
     * A origem CORTOU o histórico deste processo, e há coisa do lado de lá?
     *
     * 🔴 Não é o mesmo que "a origem declara janela". A porta pública do eproc declara janela
     * SEMPRE (`ultimos_10_eventos_publicos`), inclusive num processo novo cujos 6 eventos cabem
     * todos nela — ali nada está escondido, e oferecer a chave de acesso seria pedir uma
     * credencial ao cliente para comprar nada.
     *
     * A prova de que falta coisa vem por dois caminhos, nesta ordem:
     *
     *  1. **Contagem**, quando a origem numera os atos (o eproc numera): `total > visiveis` é
     *     aritmética, não estimativa — 10 de 71 é conferível na tela do próprio tribunal.
     *  2. **Data**, como rede de segurança: se o ato mais antigo visível é POSTERIOR à
     *     distribuição, existiu movimentação entre as duas que não estamos vendo. Serve a origem
     *     que declare janela sem numerar.
     *
     * Devolve `false` quando não dá para provar nenhum dos dois — afirmar corte sem prova é o
     * mesmo defeito da cobertura falsa, só que do outro lado.
     */
    public function historicoTruncado(): bool
    {
        if (($this->extras['janela_movimentacoes'] ?? null) === null) {
            return false;
        }

        $contagem = $this->extras['eventos_janela'] ?? null;

        if (is_array($contagem) && isset($contagem['total'], $contagem['visiveis'])) {
            return (int) $contagem['total'] > (int) $contagem['visiveis'];
        }

        if (! $this->distribuicao_em) {
            return false;
        }

        $maisAntiga = $this->movimentacoes()->min('data');

        return $maisAntiga !== null
            && \App\Support\DataBr::parse((string) $maisAntiga)?->greaterThan($this->distribuicao_em) === true;
    }

    public function foraDaCobertura(mixed $detectadaEm): bool
    {
        if (! $detectadaEm instanceof \Carbon\CarbonInterface || $this->primeira_vez_em === null) {
            return false;
        }

        $corte = $this->primeira_vez_em->copy()
            ->addMinutes(ProcessoMovimentacao::TOLERANCIA_DESCOBERTA_MINUTOS);

        return $detectadaEm->greaterThan($corte)
            && ($this->monitorado_ate === null || $detectadaEm->greaterThan($this->monitorado_ate));
    }

    /**
     * Este processo é LIDO DE CARONA: não tem assinatura, mas cai na mesma chamada de um irmão
     * monitorado — a consulta por documento devolve até 25 processos da parte pelo preço de um.
     *
     * Existe porque a carona é indistinguível de cobertura na tela: `ultima_verificacao_em` avança,
     * movimentação nova aparece, e o usuário conclui que este feito está coberto. Não está — ele
     * para de ser lido no dia em que o IRMÃO deixa de ser monitorado, sem aviso nenhum. Dizer isso
     * é o que impede a carona de virar cobertura falsa (mesma regra do `apensosDescobertos()`).
     *
     * Memoizado na instância: a tela do processo pergunta duas vezes (a linha do tempo monta a
     * trava, o rodapé escreve a ressalva) e são dois `EXISTS` idênticos na mesma request. Assinar
     * ou cancelar é sempre outra request, com outra instância — não há estado a invalidar aqui.
     */
    public function lidoDeCarona(): bool
    {
        if ($this->monitorado || ($this->participante_id === null && $this->cliente_id === null)) {
            return false;
        }

        return $this->memoCarona ??= static::query()
            ->where('monitorado', true)
            ->where('user_id', $this->user_id)
            ->where('tribunal', $this->tribunal)
            // Grau também, espelhando `chaveDeVarredura()`: 1º e 2º grau são acervos separados na
            // origem, então irmão monitorado em outro grau não dá carona nenhuma.
            ->where('grau', $this->grau)
            ->where('id', '!=', $this->id)
            ->when(
                $this->participante_id !== null,
                fn ($q) => $q->where('participante_id', $this->participante_id),
                // Espelha a precedência de `chaveDeVarredura()`: o participante manda quando
                // existe, e o cliente só define o grupo na ausência dele.
                fn ($q) => $q->whereNull('participante_id')->where('cliente_id', $this->cliente_id),
            )
            ->exists();
    }

    /**
     * De quem é este processo, como a listagem o nomeia.
     *
     * Participante vence cliente: é a parte que a fonte devolveu no feito, e é a mesma precedência
     * de `AcervoAgrupado::chaveParteSql()` — divergir faria a linha exibir um nome e o grupo que a
     * contém exibir outro. (A agenda usa a precedência INVERSA de propósito, por espelhar o digest;
     * ver `AgendaPrazos::comParte`.)
     *
     * Método no modelo porque três telas já resolviam isto inline com o mesmo `instanceof`.
     *
     * A ficha (`pessoa`) só responde quando não há cadastro: o banco a resolve pelo cliente
     * primeiro, e trocar a ordem aqui mostraria outra parte em processo com os dois.
     */
    public function nomeDaParte(): string
    {
        $parte = $this->participante ?? $this->cliente;

        return $parte instanceof Cliente
            ? $parte->nomeExibicao()
            : trim((string) ($parte ? $parte->razao_social : $this->pessoa?->nome));
    }

    /** CPF ou CNPJ de quem `nomeDaParte()` nomeia. */
    public function documentoDaParte(): ?string
    {
        $parte = $this->participante ?? $this->cliente;

        return $parte ? $parte->documento : $this->pessoa?->documento;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(Pessoa::class);
    }

    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function movimentacoes(): HasMany
    {
        return $this->hasMany(ProcessoMovimentacao::class)->orderByDesc('data')->orderByDesc('id');
    }

    /**
     * Já existe movimentação vinda do TRIBUNAL? É a pergunta "a linha de base foi feita?".
     *
     * 🔴 As publicações do DJEN (`rotulo = 'djen'`, monitoramento por OAB) NÃO contam: são o que o
     * diário publicou, não a trilha do processo. Contadas como histórico, o "Acompanhar completo"
     * de um processo nascido pela OAB ligava o monitoramento SEM consultar o tribunal até o dia
     * seguinte (processo 12137, 2026-09-30). Regra única — o serviço de monitorar, a varredura e a
     * prévia de preço perguntam aqui.
     */
    public function temHistoricoDoTribunal(): bool
    {
        return $this->movimentacoes()->where(fn ($q) => $q->whereNull('rotulo')->orWhere('rotulo', '!=', 'djen'))->exists();
    }

    /** Trilha de alterações cadastrais detectadas entre varreduras (vara, juiz, valor…). */
    public function alteracoes(): HasMany
    {
        return $this->hasMany(ProcessoAlteracao::class)->orderByDesc('detectada_em')->orderByDesc('id');
    }

    /** Pastas (rótulos de organização) em que o processo está; pode estar em várias. */
    public function pastas(): BelongsToMany
    {
        return $this->belongsToMany(ProcessoPasta::class, 'processo_pasta_itens', 'processo_id', 'pasta_id');
    }

    /** Apensos declarados pela fonte, nos dois sentidos. */
    public function vinculos(): HasMany
    {
        return $this->hasMany(ProcessoVinculo::class)->orderBy('tipo')->orderByDesc('vinculado_em');
    }

    /**
     * Apenso que NÃO está sendo monitorado, tendo este processo monitorado.
     *
     * É o buraco de cobertura que a tela precisa declarar: pagar por um feito e não pelo apenso em
     * que a decisão sai é o defeito que a feature existe para expor.
     *
     * @return \Illuminate\Support\Collection<int, ProcessoVinculo>
     */
    public function apensosDescobertos(): \Illuminate\Support\Collection
    {
        if (! $this->monitorado) {
            return collect();
        }

        return $this->vinculos
            ->filter(fn (ProcessoVinculo $v) => ! ($v->ligado?->monitorado ?? false))
            ->values();
    }

    public function documentosDescobertos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProcessoDocumento::class, 'processo_id');
    }
}
