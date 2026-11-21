<?php

namespace App\Notifications;

use App\Models\Alerta;
use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Digest diário do monitoramento: o que aconteceu na carteira.
 *
 * Nasceu do monitoramento PROCESSUAL e por um tempo foi só dele. Desde o catálogo à la carte
 * (2026-08), alerta de consulta — protesto, CADIN, dívida ativa, sanção — cai no mesmo e-mail, e
 * cada produto tem a sua palavra, o seu botão e a sua ressalva. O que separa os dois é o
 * `processo_id` no `detalhes` do alerta.
 *
 * Na cadência padrão (`imediato`), prazo e decisão NÃO passam por aqui — saem na hora. Este e-mail
 * carrega o que antes ficava mudo: movimentação relevante e mudança cadastral de severidade baixa,
 * que existiam só na Central e nunca chegavam a ninguém. Na cadência `diario` o usuário desligou o
 * e-mail imediato e TUDO chega aqui — por isso o rodapé muda de frase: prometer "prazos são
 * avisados na hora" a quem desligou o imediato é dizer o contrário do que o produto faz.
 *
 * Agrupado por CLIENTE, não por processo: é assim que o escritório divide o próprio trabalho —
 * "o que preciso ver do cliente X hoje". Ver docs/verticais/advocacia/feats/digest-e-alertas.md.
 *
 * @property Alerta[] $alertas
 */
class MonitoramentoDigestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Máximo de itens no corpo, por grupo. O resto fica na Central. */
    private const ITENS_POR_GRUPO = 6;

    /** Tópicos por seção no WhatsApp: quem tem 50 certidões recebe a lista inteira só no e-mail. */
    /** Certidões por seção no WhatsApp (18/11/2026: legenda curta embaixo da imagem do tipo). */
    private const TOPICOS_WHATSAPP = 3;

    /** IDs retomados no resumo seguinte se o job esgotar as tentativas de envio. */
    private array $alertaIds = [];

    /** Somente comprovantes de apontamento ou mudança de situação, congelados no evento. */
    private array $documentosCertidoes = [];

    public int $tries = 3;

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function failed(\Throwable $e): void
    {
        Alerta::whereIn('id', $this->alertaIds)->where('status', 'ativo')->update(['notificado_em' => null]);
        \App\Models\ProcessoMovimentacao::whereIn('id', array_column($this->vesperas, 'id'))
            ->update(['vespera_avisada_em' => null]);
        \Illuminate\Support\Facades\Log::warning('Resumo de monitoramento voltou à fila após falha de envio', [
            'alertas' => $this->alertaIds, 'erro' => $e->getMessage(),
        ]);
    }

    /** @var array<string, list<array{titulo:string,severidade:string,url:?string}>> nome da parte => itens */
    private array $grupos;

    private int $total;

    /**
     * Processos citados no e-mail inteiro (alertas + vésperas), sem repetição.
     *
     * Quando é UM só, o botão principal deixa de ser "Ver os processos" e passa a abrir aquele
     * processo. É o caso mais comum do digest e o que mais custava: o e-mail nomeava o número, o
     * botão devolvia uma listagem, e o advogado tinha de reencontrar ali o que já lhe foi dito.
     *
     * @var list<int>
     */
    private array $processos;

    /**
     * Quantos itens de cada natureza há em cada grupo: `[nome do cliente => ['processo' => n,
     * 'consulta' => n]]`.
     *
     * Existe porque este e-mail nasceu do monitoramento PROCESSUAL e chamava tudo de processo. Com
     * o catálogo à la carte, alerta de protesto, CADIN e dívida ativa passou a cair aqui — e saía
     * anunciado como "1 processo", com botão para o acervo judicial. O cliente clicava e aterrissava
     * num lugar que não tem nada a ver com o que o e-mail acabou de contar.
     *
     * @var array<string, array{processo: int, consulta: int}>
     */
    private array $naturezaPorGrupo = [];

    /** Total de itens que NÃO são de processo (monitoramento de consulta à la carte). */
    private int $totalConsultas = 0;

    /** @var list<array{titulo:string,severidade:string,url:?string,rotulo:string}> renovações de certidão, separadas dos grupos */
    private array $renovacoes = [];

    private int $renovacoesComApontamento = 0;

    /** Renovações que saíram × as que pausaram (saldo, falhas): só as primeiras são "renovadas". */
    private int $renovacoesFeitas = 0;

    private int $renovacoesNaoFeitas = 0;

    /** Acompanhamento (apontamento, sem emissão): consulta que NÃO é renovação — conta à parte. */
    private int $certidoesEmitidas = 0;

    private int $seguemComApontamento = 0;

    private int $novosApontamentos = 0;

    private int $regularizadas = 0;

    private int $emissoesEncerradas = 0;

    /** Execuções sem certidão nova (renovacao-avisos.md): cobraram, e o resumo diz o que houve. */
    private int $aindaNaoEmitidas = 0;

    private int $mesmasCertidoes = 0;

    private int $naoConsultadas = 0;

    /** @var list<array{titulo:string,severidade:string,url:?string,rotulo:string}> renovações dos próximos dias, fora dos resultados */
    private array $previstas = [];

    private int $qtdPrevistas = 0;

    /** Falta de saldo ou teto para as previstas: abre o bloco, dá o assunto e o botão. */
    private ?\App\Models\Alerta $bloqueio = null;

    /**
     * @param  array<int, Alerta>  $alertas
     * @param  array<int, string>  $nomes  id da parte => nome, resolvidos por quem monta o digest
     * @param  list<array<string,mixed>>  $vesperas  prazos que começam a correr amanhã
     * @param  string  $cadencia  cadência do usuário — muda o que o rodapé pode prometer
     */
    public function __construct(
        array $alertas,
        private array $nomesClientes = [],
        private array $nomesParticipantes = [],
        private array $vesperas = [],
        private string $cadencia = 'imediato',
    ) {
        // `total` conta só as novidades de fora da renovação de certidão, que tem seção própria.
        $this->total = 0;
        $this->grupos = [];
        $this->alertaIds = array_map(fn (Alerta $a) => (int) $a->id, $alertas);

        foreach ($alertas as $alerta) {
            if ($alerta->tipo === \App\Support\Monitoramento\RenovacaoCertidao::ALERTA_PREVISTA) {
                $this->acrescentarPrevista($alerta);

                continue;
            }

            if (in_array($alerta->tipo, \App\Support\Monitoramento\RenovacaoCertidao::TIPOS_ALERTA, true)) {
                $this->acrescentarRenovacao($alerta);

                continue;
            }

            $this->total++;
            $processoId = (int) ($alerta->detalhes['processo_id'] ?? 0);
            $nome = $this->nomeDaParte($alerta);

            $this->naturezaPorGrupo[$nome] ??= ['processo' => 0, 'consulta' => 0];
            $this->naturezaPorGrupo[$nome][$processoId > 0 ? 'processo' : 'consulta']++;

            if ($processoId <= 0) {
                $this->totalConsultas++;
            }

            $this->grupos[$nome][] = [
                'titulo' => $alerta->titulo,
                // A severidade viaja junto porque o digest deixou de ser só "o que ficou mudo": o
                // usuário em cadência diária recebe AQUI o que era imediato, e pintar um prazo como
                // "risco baixo" apagaria a única pista de urgência que o e-mail tem.
                'severidade' => in_array($alerta->severidade, ['alta', 'media', 'baixa'], true)
                    ? $alerta->severidade
                    : 'baixa',
                // Sem processo, o item aponta para o PRÓPRIO alerta na Central: é lá que está o
                // detalhe do que mudou. Antes ficava sem link, o que fazia sentido enquanto tudo
                // aqui era processo e a ausência do id era só um registro antigo.
                'url' => $processoId > 0
                    ? self::urlDoProcesso($processoId)
                    : self::urlDoAlerta((int) $alerta->id),
            ];
        }

        // Grupo mais movimentado primeiro: é onde o dia do advogado começa.
        uasort($this->grupos, fn ($a, $b) => count($b) <=> count($a));

        // Apontamento e pausa primeiro: é o que pede ação.
        usort($this->renovacoes, fn ($a, $b) => ($a['severidade'] === 'alta' ? 0 : 1) <=> ($b['severidade'] === 'alta' ? 0 : 1));
        // Falta de saldo no topo das próximas; depois, a que roda primeiro.
        usort($this->previstas, fn ($a, $b) => [$a['severidade'] !== 'alta', $a['ordem']] <=> [$b['severidade'] !== 'alta', $b['ordem']]);

        $this->processos = collect($alertas)
            ->map(fn (Alerta $a) => (int) ($a->detalhes['processo_id'] ?? 0))
            ->merge(collect($this->vesperas)->map(fn (array $v) => (int) ($v['processo_id'] ?? 0)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function acrescentarRenovacao(Alerta $alerta): void
    {
        $status = (string) ($alerta->detalhes['certidao_status'] ?? '');
        $pausa = $alerta->tipo === \App\Support\Monitoramento\RenovacaoCertidao::ALERTA_PAUSADA;
        // Classificador canônico: CRF "Irregular", "Devedor" e "Inapta" também são apontamento.
        $positiva = ! $pausa && \App\Support\Monitoramento\RenovacaoCertidao::temApontamento($status);
        // O que aconteceu vem do aviso (`RenovacaoCertidao::avisarRenovada/avisarPausa`); aviso
        // antigo, sem `evento`, segue a regra de antes: renovada ou não renovada.
        $evento = (string) ($alerta->detalhes['evento'] ?? ($pausa ? 'nao_renovada' : 'renovada'));
        if (! $pausa && ($positiva || in_array($evento, ['apontamento_novo', 'regularizada'], true))
            && in_array($evento, ['emitida', 'renovada', 'apontamento', 'apontamento_novo', 'regularizada'], true)
            && ! empty($alerta->detalhes['arquivo_path'])) {
            $this->documentosCertidoes[] = [
                'user_id' => (int) $alerta->user_id,
                'path' => $alerta->detalhes['arquivo_path'],
                'fonte' => $alerta->detalhes['certidao_nome'] ?? 'Certidão',
                'alvo' => $alerta->detalhes['alvo_nome'] ?? $alerta->titulo,
                'status' => $status,
            ];
        }
        match ($evento) {
            'emitida' => $this->certidoesEmitidas++,
            'apontamento' => $this->seguemComApontamento++,
            'apontamento_novo' => $this->novosApontamentos++,
            'regularizada' => $this->regularizadas++,
            'nao_emitida' => $this->emissoesEncerradas++,
            'nao_renovada' => $this->renovacoesNaoFeitas++,
            'nao_emitida_ainda' => $this->aindaNaoEmitidas++,
            'mesma_certidao' => $this->mesmasCertidoes++,
            'falhou' => $this->naoConsultadas++,
            default => $this->renovacoesFeitas++,
        };
        // Sem certidão nova, o que importa é a frase inteira: o que a origem fez e quando tentamos de novo.
        $semCertidaoNova = in_array($evento, ['nao_emitida_ainda', 'mesma_certidao', 'falhou'], true);
        if ($positiva && $evento === 'renovada') {
            $this->renovacoesComApontamento++;
        }

        $this->renovacoes[] = [
            'titulo' => self::semCustosCertidao(isset($alerta->detalhes['certidao_nome'], $alerta->detalhes['alvo_nome'])
                ? $alerta->detalhes['certidao_nome'].' · '.$alerta->detalhes['alvo_nome']
                : ($semCertidaoNova
                ? (string) $alerta->descricao
                : $alerta->titulo.(! $pausa && ! empty($alerta->detalhes['valida_ate']) ? ' · vale até '.$alerta->detalhes['valida_ate'] : ''))),
            'descricao' => self::semCustosCertidao($alerta->detalhes['mensagem'] ?? ($pausa ? (string) $alerta->descricao : '')),
            'severidade' => $alerta->severidade === 'alta' ? 'alta' : 'baixa',
            'url' => $alerta->detalhes['arquivo_url'] ?? url('/app/consultas/vencimentos'),
            'rotulo' => match (true) {
                ($alerta->detalhes['pausada'] ?? false) => 'Acompanhamento pausado',
                $evento === 'nao_emitida' => 'Não emitida',
                $pausa => 'Acompanhamento pausado',
                $evento === 'nao_emitida_ainda' => 'Ainda não emitida',
                $evento === 'mesma_certidao' => 'Mesma certidão',
                $evento === 'falhou' => 'Não consultada',
                $evento === 'apontamento' => 'Segue com apontamento',
                $evento === 'emitida' => 'Emitida'.($positiva ? ' · com apontamento' : (! isset($alerta->detalhes['mensagem']) && $status !== '' ? ' · '.$status : '')),
                $evento === 'regularizada' => 'Regularizada'.(! isset($alerta->detalhes['mensagem']) && $status !== '' ? ' · '.$status : ''),
                $evento === 'apontamento_novo' => 'Novo apontamento',
                $positiva => 'Renovada · com apontamento',
                default => 'Renovada'.(! isset($alerta->detalhes['mensagem']) && $status !== '' ? ' · '.$status : ''),
            },
            'tom' => match (true) {
                $pausa, $positiva, ($alerta->detalhes['pausada'] ?? false) => 'atencao',
                $semCertidaoNova => 'neutro',
                default => 'sucesso',
            },
        ];
    }

    /** Aviso ANTES: a renovação dos próximos dias, ou o saldo/teto que não a cobre. */
    private function acrescentarPrevista(Alerta $alerta): void
    {
        $evento = (string) ($alerta->detalhes['evento'] ?? 'prevista');
        if ($evento !== 'prevista') {
            $this->bloqueio = $alerta;
        } else {
            $this->qtdPrevistas++;
        }

        $this->previstas[] = [
            'titulo' => self::semCustosCertidao(isset($alerta->detalhes['certidao_nome'], $alerta->detalhes['alvo_nome'])
                ? $alerta->detalhes['certidao_nome'].' · '.$alerta->detalhes['alvo_nome']
                : ($evento === 'prevista' ? $alerta->titulo : (string) $alerta->descricao)),
            'descricao' => self::semCustosCertidao($alerta->detalhes['mensagem'] ?? ''),
            'severidade' => $alerta->severidade === 'alta' ? 'alta' : 'baixa',
            'url' => $evento === 'falta_saldo' ? url('/app/saldo') : ($evento === 'teto' ? url('/app/monitoramento') : url('/app/consultas/vencimentos')),
            'rotulo' => match ($evento) {
                'falta_saldo' => 'Falta saldo',
                'teto' => 'Teto de consumo',
                default => 'Prevista',
            },
            'ordem' => (string) ($alerta->detalhes['prevista_em'] ?? ''),
            'tom' => $evento === 'prevista' ? 'prevista' : 'atencao',
        ];
    }

    /**
     * Uma certidão do resumo em linhas rotuladas. O item é montado para o e-mail, com tudo colado
     * por " · ": o título é "fonte · titular · vale até X" e o rótulo "situação · resultado".
     *
     * @return list<string>
     */
    private static function blocoWhatsapp(array $item): array
    {
        $partes = array_values(array_filter(array_map('trim',
            explode(' · ', (string) preg_replace('/[\r\n*]+/u', ' ', (string) $item['titulo'])))));
        $linhas = ['*'.($partes[0] ?? 'Certidão').'*'];
        foreach (array_slice($partes, 1) as $parte) {
            $linhas[] = preg_match('/^vale até\s+(.+)$/iu', $parte, $m) === 1 ? '*Válida até:* '.$m[1] : '*Titular:* '.$parte;
        }

        $rotulo = array_values(array_filter(array_map('trim', explode(' · ', (string) ($item['rotulo'] ?? '')))));
        if (isset($rotulo[0])) {
            $linhas[] = '*Situação:* '.$rotulo[0];
        }
        if (isset($rotulo[1])) {
            $linhas[] = '*Resultado:* '.mb_strtoupper(mb_substr($rotulo[1], 0, 1)).mb_substr($rotulo[1], 1);
        }

        // A descrição é prosa do e-mail ("Resultado: Positiva. Válida até X. Próxima consulta: Y.");
        // no WhatsApp cada frase vira uma linha, sem o ponto final.
        $descricao = trim(str_replace('—', '-', (string) ($item['descricao'] ?? '')));
        foreach (preg_split('/(?<=\.)\s+/u', $descricao) ?: [] as $frase) {
            $frase = self::fraseRotulada(rtrim(trim($frase), '.'));
            if ($frase !== null) {
                $linhas[] = $frase;
            }
        }

        return $linhas;
    }

    /**
     * Frase do e-mail como "Rótulo: valor" para o WhatsApp. `null` = a frase só repete a Situação
     * da linha de cima ("A origem ainda não emitiu" sob "Situação: Ainda não emitida").
     */
    private static function fraseRotulada(string $frase): ?string
    {
        if ($frase === '' || preg_match('/^(A origem ainda não emitiu|Não conseguimos consultar hoje)$/iu', $frase) === 1) {
            return null;
        }

        return match (true) {
            preg_match('/^Válida até\s+(.+)$/iu', $frase, $m) === 1 => '*Válida até:* '.$m[1],
            preg_match('/^(?:Tentamos|Tentaremos|Tentar emitir|Consultar|Vamos tentar) de novo em\s+(.+)$/iu', $frase, $m) === 1 => '*Próxima tentativa:* '.$m[1],
            preg_match('/^Renovar em\s+(.+)$/iu', $frase, $m) === 1 => '*Renovação prevista:* '.$m[1],
            // Frase que já é "Rótulo: valor" ("Resultado: Positiva", "Próxima consulta: 16/12").
            preg_match('/^([\p{L} ]{3,30}):\s+(.+)$/u', $frase, $m) === 1 => '*'.$m[1].':* '.$m[2],
            default => $frase,
        };
    }

    /** Remove só os trechos financeiros do aviso, inclusive em eventos antigos da Central. */
    private static function semCustosCertidao(string $texto): string
    {
        return trim(preg_replace([
            '/,\s*(?:por R\$\s*[\d.,]+|sem custo pela sua tabela de hoje)\./iu',
            '/(?:R\$\s*[\d.,]+ por (?:consulta|renovação|tentativa)|Sem custo pela sua tabela de hoje)\.\s*/iu',
            '/Faltam R\$\s*[\d.,]+ no saldo/iu',
            '/\s*O valor voltou ao saldo\./u',
        ], ['.', '', 'Falta saldo', ''], $texto));
    }

    private function qtdPrevistasTexto(): string
    {
        return $this->qtdPrevistas === 1
            ? '1 renovação de certidão prevista'
            : $this->qtdPrevistas.' renovações de certidão previstas';
    }

    private function qtdRenovadas(): string
    {
        return $this->renovacoesFeitas === 1 ? '1 certidão renovada' : $this->renovacoesFeitas.' certidões renovadas';
    }

    /** Só renovação e pausa de renovação — sem acompanhamento no dia. */
    private function soRenovacao(): bool
    {
        return $this->certidoesEmitidas + $this->seguemComApontamento + $this->emissoesEncerradas
            + $this->aindaNaoEmitidas + $this->mesmasCertidoes + $this->naoConsultadas
            + $this->novosApontamentos + $this->regularizadas === 0;
    }

    /**
     * "1 certidão renovada, 2 seguem com apontamento e 1 não emitida hoje": cada evento pelo
     * nome dele — acompanhamento não é renovação. O primeiro item leva "certidão".
     */
    private function resumoRenovacoes(): string
    {
        $q = fn (int $n, string $um, string $varios) => $n === 1 ? "1 {$um}" : "{$n} {$varios}";
        $partes = [];
        foreach ([
            [$this->renovacoesFeitas, ['certidão renovada', 'certidões renovadas'], ['renovada', 'renovadas']],
            [$this->certidoesEmitidas, ['certidão emitida', 'certidões emitidas'], ['emitida', 'emitidas']],
            [$this->novosApontamentos, ['certidão com novo apontamento', 'certidões com novo apontamento'], ['com novo apontamento', 'com novo apontamento']],
            [$this->regularizadas, ['certidão regularizada', 'certidões regularizadas'], ['regularizada', 'regularizadas']],
            [$this->seguemComApontamento, ['certidão segue com apontamento', 'certidões seguem com apontamento'], ['segue com apontamento', 'seguem com apontamento']],
            [$this->aindaNaoEmitidas, ['certidão ainda não emitida', 'certidões ainda não emitidas'], ['ainda não emitida', 'ainda não emitidas']],
            [$this->mesmasCertidoes, ['certidão igual à atual', 'certidões iguais às atuais'], ['igual à atual', 'iguais às atuais']],
            [$this->naoConsultadas, ['certidão não consultada', 'certidões não consultadas'], ['não consultada', 'não consultadas']],
            [$this->renovacoesNaoFeitas, ['renovação não feita', 'renovações não feitas'], ['renovação não feita', 'renovações não feitas']],
            [$this->emissoesEncerradas, ['certidão não emitida', 'certidões não emitidas'], ['não emitida', 'não emitidas']],
        ] as [$n, $comNome, $curto]) {
            if ($n > 0) {
                $partes[] = $q($n, ...($partes === [] ? $comNome : $curto));
            }
        }
        $ultima = array_pop($partes);

        return ($partes === [] ? $ultima : implode(', ', $partes).' e '.$ultima).' hoje';
    }

    /**
     * Assunto do resumo que só tem renovação: "renovada" nunca descreve uma pausa nem uma
     * prevista. A falta de saldo vem antes de tudo — é o aviso que ainda dá tempo de agir.
     */
    private function assuntoRenovacoes(): string
    {
        $total = count($this->renovacoes);

        return match (true) {
            $this->bloqueio !== null => (string) $this->bloqueio->titulo,
            $total === 0 => $this->qtdPrevistasTexto(),
            $this->renovacoesNaoFeitas === $total => $total === 1
                ? '1 renovação de certidão não foi feita'
                : $total.' renovações de certidão não foram feitas',
            $this->emissoesEncerradas === $total => 'Paramos de tentar emitir '.($total === 1 ? '1 certidão' : $total.' certidões'),
            default => mb_strlen($this->resumoRenovacoes()) > 110
                ? $total.' atualizações de certidões hoje' : $this->resumoRenovacoes(),
        };
    }

    public function toWhatsapp(object $notifiable): ?\App\Support\Whatsapp\AvisoWhatsapp
    {
        $total = count($this->renovacoes);
        if ($total === 0 && $this->previstas === []) {
            return null;
        }

        $nome = trim((string) strtok((string) ($notifiable->name ?? ''), ' '));
        $frases = [];
        if ($total === 0) {
            // Só aviso ANTES: nada rodou hoje.
        } elseif (! $this->soRenovacao()) {
            $frases[] = $this->resumoRenovacoes();
        } elseif ($this->renovacoesFeitas > 0) {
            $frases[] = $this->qtdRenovadas().' hoje'
                .($this->renovacoesComApontamento > 0 ? ', '.$this->renovacoesComApontamento.' com apontamento' : '');
        }
        if ($this->soRenovacao() && $this->renovacoesNaoFeitas > 0) {
            $frases[] = ($this->renovacoesNaoFeitas === 1
                ? '1 renovação de certidão não foi feita'
                : $this->renovacoesNaoFeitas.' renovações de certidão não foram feitas')
                .($this->renovacoesFeitas === 0 ? ' hoje' : '');
        }
        if ($this->qtdPrevistas > 0) {
            $frases[] = $this->qtdPrevistasTexto().' para os próximos dias';
        }
        // A falta de saldo não vai no resumo: é o primeiro tópico dos próximos dias.
        if ($frases === [] && $this->bloqueio !== null) {
            $frases[] = rtrim((string) $this->bloqueio->titulo, '.');
        }

        // Um bloco por certidão, na mesma ordem do e-mail: fonte em negrito e uma informação por
        // linha (padrão aprovado em 18/11/2026). A "Situação" já diz se é de hoje ou prevista.
        // Saudação e uma contagem por linha: a frase única com três contagens não se lia no celular.
        $linhas = [$nome !== '' ? "Olá, {$nome}." : 'Olá.', ...$frases];
        foreach ([$this->renovacoes, $this->previstas] as $itens) {
            foreach (array_slice($itens, 0, self::TOPICOS_WHATSAPP) as $item) {
                $linhas[] = '';
                array_push($linhas, ...self::blocoWhatsapp($item));
            }
            if (count($itens) > self::TOPICOS_WHATSAPP) {
                $linhas[] = '';
                $linhas[] = '+ '.(count($itens) - self::TOPICOS_WHATSAPP).' no e-mail';
            }
        }

        $anexo = app(\App\Support\Monitoramento\AnexosCertidoes::class)->preparar($this->documentosCertidoes, (int) ($notifiable->id ?? 0));
        if ($anexo !== null) {
            $linhas[] = '';
            $linhas[] = self::fraseAnexo($anexo['quantidade']);
        }

        return new \App\Support\Whatsapp\AvisoWhatsapp(
            chave: 'renovacoes:'.$notifiable->id.':'.now('America/Sao_Paulo')->format('Y-m-d'),
            texto: implode("\n", [
                ...$linhas,
                '',
                'Ver no OficialData:',
                url('/app/consultas/vencimentos'),
            ]),
            arquivoPath: $anexo['path'] ?? null,
            nomeArquivo: $anexo['nome'] ?? null,
            imagem: \App\Support\Whatsapp\ImagemAviso::MONITORAMENTO_CERTIDOES,
        );
    }

    private static function urlDoProcesso(int $id): string
    {
        return url('/app/processos/'.$id);
    }

    private static function urlDoAlerta(int $id): string
    {
        return url('/app/alertas/'.$id);
    }

    private function nomeDaParte(Alerta $alerta): string
    {
        if ($alerta->cliente_id && isset($this->nomesClientes[$alerta->cliente_id])) {
            return $this->nomesClientes[$alerta->cliente_id];
        }

        if ($alerta->participante_id && isset($this->nomesParticipantes[$alerta->participante_id])) {
            return $this->nomesParticipantes[$alerta->participante_id];
        }

        // Processo monitorado por número avulso não tem parte no cadastro — e continua precisando
        // aparecer. Balde nomeado é melhor que sumir do e-mail.
        return 'Sem cliente vinculado';
    }

    public function via(object $notifiable): array
    {
        // WhatsApp só quando há renovação: é o único item do resumo que o cliente pediu para
        // receber no dia, e um WhatsApp diário de "novidades" viraria ruído.
        return $this->renovacoes === [] && $this->previstas === [] ? ['mail'] : ['mail', \App\Notifications\Channels\WhatsappChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $partes = count($this->grupos);
        $vesperas = count($this->vesperas);

        $mail = Blocos::comEtiqueta(new MailMessage, 'Resumo do dia', Blocos::AMBAR);

        $temProcesso = $this->total > $this->totalConsultas || $vesperas > 0;
        $temConsulta = $this->totalConsultas > 0;

        // O assunto anuncia o que é MAIS caro perder. Prazo que começa amanhã vence a contagem de
        // novidades: quem lê a caixa de entrada na diagonal precisa ver a data, não o volume.
        //
        // Fora isso, o assunto diz de QUAL produto é a novidade — "nos seus processos" num e-mail
        // sobre protesto em cartório manda o leitor procurar no lugar errado antes mesmo de abrir.
        $novidades = $this->total.' '.($this->total === 1 ? 'novidade' : 'novidades');
        $renovadas = count($this->renovacoes);
        $soCertidoes = ($renovadas > 0 || $this->previstas !== []) && $this->total === 0 && $vesperas === 0;
        $mail->subject(match (true) {
            $soCertidoes => $this->assuntoRenovacoes(),
            $vesperas > 0 => $vesperas.' '.($vesperas === 1 ? 'prazo começa' : 'prazos começam').' a correr amanhã',
            $temProcesso && $temConsulta => $novidades.' na sua carteira',
            $temConsulta => $novidades.' no seu monitoramento',
            default => $novidades.' nos seus processos',
        });

        $mail->greeting(match (true) {
            $soCertidoes && $renovadas > 0 => 'Resumo das certidões',
            $this->total > 0 || $renovadas > 0 => 'O que mudou hoje na sua carteira',
            $this->previstas !== [] && $vesperas === 0 => 'Próximas renovações de certidão',
            default => 'Sua agenda de amanhã',
        });

        // A véspera vem ANTES do resumo: é a única parte do e-mail com prazo próprio, e enterrá-la
        // sob a lista de novidades faria dela nota de rodapé de um dia útil que não volta.
        if ($vesperas > 0) {
            $mail->line(Blocos::aviso(
                $vesperas === 1
                    ? 'Um prazo começa a correr amanhã'
                    : $vesperas.' prazos começam a correr amanhã',
                'A data é o INÍCIO da contagem, não o vencimento — o prazo final depende do ato e '
                    .'do rito, e não é calculado aqui.',
                'atencao',
            ));

            $mail->line(Blocos::listaAlertas(array_map(fn (array $v) => [
                'titulo' => $v['processo'].' — '.$v['detalhe']
                    .' · começa em '.$v['data']->format('d/m/Y'),
                'severidade' => 'media',
                'valor_risco' => 0.0,
                'url' => ($v['processo_id'] ?? 0) > 0
                    ? self::urlDoProcesso((int) $v['processo_id'])
                    : null,
            ], array_slice($this->vesperas, 0, self::ITENS_POR_GRUPO))));

            if ($vesperas > self::ITENS_POR_GRUPO) {
                $mail->line('E mais **'.($vesperas - self::ITENS_POR_GRUPO)
                    .'** na agenda de prazos.');
            }
        }

        if ($renovadas > 0) {
            $mail->line($this->renovacoesFeitas === count($this->renovacoes) ? '**Certidões renovadas**' : '**Renovação de certidões**');
            $mail->line(new \Illuminate\Support\HtmlString(view('emails.partials.certidoes-resumo', [
                'itens' => $this->renovacoes,
            ])->render()));
        }

        // Separado dos resultados: o que vai rodar nos próximos dias ainda não aconteceu.
        if ($this->previstas !== []) {
            // Sozinho no e-mail, o título da seção repetiria a saudação.
            if ($renovadas > 0 || $this->total > 0 || $vesperas > 0) {
                $mail->line('**Próximas renovações**');
            }
            $mail->line(new \Illuminate\Support\HtmlString(view('emails.partials.certidoes-resumo', [
                'itens' => $this->previstas,
            ])->render()));
        }

        if ($this->total > 0) {
            $mail->line('Registramos **'.$this->total.'** '
                .($this->total === 1 ? 'novidade' : 'novidades')
                .' em '.$partes.' '.($partes === 1 ? 'cliente' : 'clientes').'.');
        }

        foreach ($this->grupos as $nome => $itens) {
            $mail->line('**'.$nome.'** — '.count($itens).' '.$this->substantivoDoGrupo($nome, count($itens)));

            $mostrados = array_slice($itens, 0, self::ITENS_POR_GRUPO);
            $mail->line(Blocos::listaAlertas(array_map(
                fn (array $item) => $item + ['valor_risco' => 0.0],
                $mostrados,
            )));

            $resto = count($itens) - count($mostrados);

            if ($resto > 0) {
                $mail->line('E mais **'.$resto.'** neste cliente.');
            }
        }

        // O botão leva ao que o e-mail acabou de anunciar. Um botão que aterrissa longe do assunto
        // custa a mesma busca que o e-mail existia para poupar.
        //
        // Ordem de precisão: um único processo citado (e nada de consulta junto) ⇒ a tela DELE, com
        // a linha do tempo onde a novidade está; prazo amanhã ⇒ a agenda; qualquer mistura, ou só
        // consulta ⇒ a Central de alertas, que é a única tela que mostra os dois produtos.
        [$rotulo, $destino] = match (true) {
            $soCertidoes && $this->bloqueio?->detalhes['evento'] === 'falta_saldo' => ['Adicionar saldo', url('/app/saldo')],
            $soCertidoes => ['Ver os vencimentos', url('/app/consultas/vencimentos')],
            count($this->processos) === 1 && ! $temConsulta => ['Ver o processo', self::urlDoProcesso($this->processos[0])],
            $vesperas > 0 => ['Ver a agenda de prazos', url('/app/prazos')],
            $temConsulta => ['Ver os alertas', url('/app/alertas')],
            default => ['Ver os processos', url('/app/processos/acervo')],
        };

        $mail->action($rotulo, $destino);

        // Resumo só de renovação de certidão: a frase de cadência fala de prazos e movimentações
        // que não estão neste e-mail (e, na semanal, chamaria o resumo de "exceção de véspera").
        if ($this->total > 0 || $vesperas > 0) {
            $mail->line(match (true) {
                // Na cadência padrão a promessa vale e precisa ser lembrada — mas prometer prazo e
                // decisão a quem só monitora consulta é falar de um produto que ele não contratou.
                $this->cadencia === 'imediato' && $temProcesso => 'Prazos e decisões não esperam este resumo — eles são avisados na hora.',
                $this->cadencia === 'imediato' => 'Mudança grave é avisada na hora — este resumo junta o que ficaria só na Central.',
                $this->cadencia === 'diario' => 'Você escolheu receber tudo uma vez por dia, inclusive prazos e decisões. '
                    .'Para voltar ao aviso na hora, mude a cadência em Configurações › Notificações.',
                // Semanal só recebe este e-mail por causa da véspera: a data já está marcada e não
                // volta. Dizer isso evita que o e-mail pareça um erro de cadência.
                default => 'Você escolheu receber as movimentações uma vez por semana. Este aviso é '
                    .'exceção: prazo que começa a correr não espera o resumo de segunda.',
            });
        }

        // Cada produto tem a sua ressalva. Só a judicial, num e-mail que só fala de certidão e
        // protesto, é ressalva de coisa nenhuma.
        if ($temProcesso) {
            $mail->line('Serviço auxiliar de acompanhamento. Não substitui a consulta ao Diário de '
                .'Justiça nem ao sistema do tribunal, e não constitui aviso oficial de prazo.');
        }

        if ($temConsulta) {
            $mail->line('Cada consulta vale para a data em que foi feita e não substitui a emissão '
                .'do documento junto ao órgão.');
        }

        if ($renovadas > 0 || $this->previstas !== []) {
            $anexo = app(\App\Support\Monitoramento\AnexosCertidoes::class)->preparar($this->documentosCertidoes, (int) ($notifiable->id ?? 0));
            if ($anexo !== null) {
                try {
                    $mail->attachData(\Illuminate\Support\Facades\Storage::disk('local')->get($anexo['path']), $anexo['nome'], ['mime' => 'application/pdf']);
                    $mail->line(self::fraseAnexo($anexo['quantidade']));
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            $mail->line('Gerencie o acompanhamento em Consultas ou no Monitoramento.');
        }

        return $mail->line('Para ajustar estes avisos, vá em Configurações › Notificações.');
    }

    /**
     * "processo(s)", "consulta(s)" ou "novidade(s)" — a palavra que descreve o que este cliente
     * juntou no dia. Grupo misto não vira "processos": o neutro é o único que não mente.
     */
    private function substantivoDoGrupo(string $nome, int $quantos): string
    {
        $natureza = $this->naturezaPorGrupo[$nome] ?? ['processo' => 0, 'consulta' => 0];

        return match (true) {
            $natureza['consulta'] === 0 => $quantos === 1 ? 'processo' : 'processos',
            $natureza['processo'] === 0 => $quantos === 1 ? 'consulta' : 'consultas',
            default => $quantos === 1 ? 'novidade' : 'novidades',
        };
    }

    private static function fraseAnexo(int $quantidade): string
    {
        return $quantidade === 1 ? 'Comprovante da fonte em anexo.' : $quantidade.' comprovantes da fonte em um PDF anexo.';
    }
}
