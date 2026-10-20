<?php

namespace App\Console\Commands;

use App\Models\AdminPendencia;
use App\Notifications\RpaCanarioQuebrouAdmin;
use App\Services\Consultas\Cndt\CndtOrigem;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Consultas\Saude\ProvaDeVida;
use App\Services\Rpa\CndtDisponibilidade;
use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use App\Support\HoraBr;
use App\Support\ProxyResidencial;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Canário da camada RPA — roda agendado e valida a FORMA do retorno de cada portal, nunca o valor.
 *
 * Por que existe: o layout dessas origens quebra sem aviso e sem changelog (§4 dos docs de alvo).
 * Sem canário, quem descobre a mudança é o cliente — depois de o custo (emolumento no ONR, OCR na
 * CNDT) já ter saído. Com canário, descobrimos de graça, antes.
 *
 * 🔴 **Custo: R$ 0 por corrida, em todo alvo.** Nenhum canário faz login, protocola ou emite: abre
 * a tela PÚBLICA e confere que os campos de que o fluxo depende continuam existindo, com o atributo
 * que a medição registrou.
 *
 * Alvos: `onr` (ONR / RI Digital) e `cndt` (TST). `--alvo=all` (padrão) roda os dois; a falha de um
 * não impede o outro, e o exit code é a pior das corridas.
 */
class RpaCanarioCommand extends Command
{
    protected $signature = 'rpa:canario
                            {--alvo=all : onr | cndt | all}
                            {--json : devolve o retorno cru do container}
                            {--sem-aviso : não notifica o admin, só reporta na saída}';

    protected $description = 'Valida a FORMA dos portais do RPA (ONR, CNDT). Não loga, não protocola, não emite. R$ 0';

    /**
     * alvo => rótulo humano + as CHAVES DE FONTE que aquele portal serve.
     *
     * ⚠️ Os dois alvos falam com origens diferentes desde 2026-09-05: o `onr` passa pelo contêiner
     * de RPA, o `cndt` vai por HTTP direto ({@see CndtOrigem}) porque o TST virou API JSON. Quem
     * roteia é o `handle()` — não presumir `RpaClient` para todo alvo.
     *
     * 🔴 **`fontes` não é decoração: é o que tira a fonte da venda quando a forma quebra.** Alvo
     * novo que esquecer de declará-las vende com o portal quebrado em silêncio — foi o que
     * aconteceu com a Pesquisa Prévia até 2026-09-08. Quem cobra a declaração é
     * `tests/Feature/Rpa/CanarioDisjuntorFormaTest.php`, que também confere se a chave existe no
     * `FonteRegistry`.
     *
     * ⚠️ O ONR serve SÓ a `pesquisa_previa_bens`. `registradores_matricula` e
     * `registradores_certidao` são do RI Digital mas vão pela InfoSimples, não pelo contêiner —
     * derrubá-las por causa da tela de login do ONR seria tirar da venda o que não depende dela.
     */
    private const ALVOS = [
        'onr' => ['rotulo' => 'ONR / RI Digital', 'fontes' => ['pesquisa_previa_bens']],
        'cndt' => ['rotulo' => 'CNDT / TST', 'fontes' => ['cndt']],
    ];

    /**
     * Prefixo do marcador "a forma deste alvo já foi aferida hoje".
     *
     * 🔴 Existe por causa de 2026-09-12: o portal do RI Digital ficou inalcançável das 05:00 às
     * 08:00 de São Paulo (quatro rotas seguidas morrendo em `Navigation timeout of 45000 ms
     * exceeded`, nenhuma chegando a ler a página), a corrida diária das 07:20 caiu dentro da janela
     * e a FORMA ficou 24 h sem vigilância — não porque o canário reprovou, mas porque nunca chegou
     * à página. Às 08:00 o portal respondia em 220 ms outra vez.
     *
     * O marcador é o que permite repescar sem virar cadência: {@see routes/console.php} agenda
     * slots extras que se APAGAM sozinhos assim que a leitura do dia acontece.
     */
    private const CACHE_AFERIDA = 'rpa:canario:forma-aferida:';

    /**
     * Os códigos que PROVAM que o canário leu a página — e que portanto encerram a aferição do dia.
     *
     * 🔴 O critério é "leu", não "passou": quebra de forma e captcha exigido são VEREDITOS sobre a
     * forma, e repescar depois de um veredito só produziria o mesmo e-mail sobre a mesma quebra. Já
     * `TIMEOUT`, `RPA_INALCANCAVEL` e as indisponibilidades de origem não são veredito nenhum — a
     * corrida não aferiu nada e o dia continua em aberto.
     *
     * Código novo e desconhecido cai FORA desta lista de propósito: a consequência é uma corrida
     * extra de graça (o canário não loga e não protocola), enquanto o erro contrário é o silêncio
     * de 24 h que esta lista existe para impedir.
     */
    public const CODIGOS_COM_VEREDITO = [...CndtDisponibilidade::CODIGOS_LAYOUT, 'CAPTCHA_VISIVEL'];

    /**
     * A forma deste alvo já foi aferida hoje? Lido pelo AGENDAMENTO, não pelo comando.
     *
     * Público e estático porque quem pergunta é o `skip()` de `routes/console.php`, avaliado a cada
     * minuto pelo scheduler — não há comando instanciado ali.
     */
    public static function formaAferidaHoje(string $alvo): bool
    {
        return Cache::get(self::CACHE_AFERIDA.$alvo) === self::hoje();
    }

    /** O dia no fuso do OPERADOR, que é o fuso em que os slots foram escolhidos. */
    private static function hoje(): string
    {
        return now()->timezone(HoraBr::FUSO)->toDateString();
    }

    /**
     * Guarda a DATA, nunca um booleano: a virada da meia-noite passa a ser comparação de string, em
     * vez de depender de o TTL vencer no instante exato. As 36 h cobrem o dia com folga e somem
     * sozinhas — marcador esquecido não cancela a corrida de amanhã.
     */
    /**
     * Prefixo do marcador "a forma deste alvo já foi conferida NESTA HORA".
     *
     * 🔴 Irmão do {@see CACHE_AFERIDA}, com granularidade diferente porque responde a outra
     * pergunta. O diário existe para a forma não ficar 24 h sem vigilância; este existe porque a
     * conferência de forma passou a custar BANDA PAGA em 2026-09-06, e o canário roda 144×/dia.
     * A vivacidade continua em toda corrida — é ela que pega a origem caindo.
     */
    private const CACHE_FORMA_HORA = 'rpa:canario:forma-hora:';

    /** A hora corrente no fuso do operador, que é como os slots são pensados. */
    private static function horaCorrente(): string
    {
        return now()->timezone(HoraBr::FUSO)->format('Y-m-d-H');
    }

    /** Vale conferir a forma agora, ou já foi conferida nesta hora? */
    private function conferirFormaAgora(string $alvo): bool
    {
        return Cache::get(self::CACHE_FORMA_HORA.$alvo) !== self::horaCorrente();
    }

    /**
     * Só marca quem REALMENTE leu as páginas. Marcar numa corrida de vivacidade deixaria a forma
     * sem conferência por uma hora inteira sem que ninguém a tivesse olhado.
     */
    private function marcarFormaDaHora(string $alvo): void
    {
        Cache::put(self::CACHE_FORMA_HORA.$alvo, self::horaCorrente(), now()->addHours(2));
    }

    private function marcarFormaAferida(string $alvo): void
    {
        Cache::put(self::CACHE_AFERIDA.$alvo, self::hoje(), now()->addHours(36));
    }

    public function handle(RpaClient $rpa): int
    {
        if (! config('rpa.canario.ativo', true)) {
            $this->comment('Canário desligado em config("rpa.canario.ativo").');

            return self::SUCCESS;
        }

        $pedido = (string) $this->option('alvo');
        $alvos = $pedido === 'all' ? array_keys(self::ALVOS) : array_filter([$pedido], fn ($a) => isset(self::ALVOS[$a]));

        if ($alvos === []) {
            $this->error("Alvo inválido: {$pedido}. Use onr | cndt | all.");

            return self::INVALID;
        }

        $pior = self::SUCCESS;

        foreach ($alvos as $alvo) {
            $rotulo = self::ALVOS[$alvo]['rotulo'];
            $this->line("── {$rotulo} ──");

            // O canário do ONR precisa do contêiner e do token; o da CNDT não — barrar os dois por
            // falta de `RPA_TOKEN` deixaria a origem que mais muda sem vigilância nenhuma.
            if ($alvo === 'onr' && ! $rpa->configurado()) {
                $this->warn('RPA_TOKEN ausente — canário do ONR não roda. Isto não é falha do portal.');

                continue;
            }

            // Medido ANTES da corrida: a pendência é da TRANSIÇÃO (vendia, parou), não do estado.
            // Sem isto, uma fonte que já estava fora abriria pendência a cada dez minutos.
            $vendiaAntes = ! $this->foraDoCatalogo($alvo);

            // A forma é a parte cara (duas páginas HTML pela saída paga); a vivacidade é leve e
            // continua em toda corrida. Só a CNDT tem esta separação — o ONR vai pelo contêiner.
            $conferirForma = $alvo !== 'cndt' || $this->conferirFormaAgora($alvo);

            $resultado = $alvo === 'cndt'
                ? (new CndtOrigem)->canario(conferirForma: $conferirForma)
                : $rpa->canario();
            $estado = EstadoLeitura::de($resultado['estado'] ?? null);

            if ($this->option('json')) {
                $this->line((string) json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            } else {
                $this->tabela($resultado);
            }

            if ($estado === EstadoLeitura::SUCESSO) {
                // A leitura do dia aconteceu: os slots de repescagem do agendamento se apagam.
                $this->marcarFormaAferida($alvo);

                if ($conferirForma) {
                    $this->marcarFormaDaHora($alvo);
                }

                // 🔴 Corrida verde REAPROVA a fonte, e não só imprime bonito. O disjuntor vence em
                // 10 min mas o streak dura 180: sem zerar aqui, a fonte voltava ao catálogo com 3
                // falhas já contadas e a primeira intercorrência seguinte a derrubava de novo. A
                // corrida é uma ida real à origem, custo R$ 0 — é prova de que ela responde.
                if ($alvo === 'cndt') {
                    (new CndtDisponibilidade)->registrarSucesso();
                }

                // Só o que o CANÁRIO derrubou. Fonte `fora` por falha paga real não volta por uma
                // corrida verde: o canário mede forma, não entrega.
                foreach (self::ALVOS[$alvo]['fontes'] as $chave) {
                    app(FonteSaudeService::class)->reabrirSeDerrubadaPeloCanario($chave);
                    ProvaDeVida::registrarCanario($chave);
                }

                // A corrida passou, então a SAÍDA respondeu — e ela é compartilhada, não é por
                // fonte. Fica fora do laço de propósito: dentro, rodaria uma vez por fonte do alvo.
                app(FonteSaudeService::class)->reabrirSeDerrubadaPeloEgresso();

                // A fonte voltou ao catálogo: a pendência que anunciou a saída não descreve mais
                // nada. Só fecha o que ESTE alvo abriu, e só se ainda estiver aberta.
                if (! $this->foraDoCatalogo($alvo)) {
                    $this->resolverPendencia(self::ALVOS[$alvo]['rotulo']);
                }

                // 🔴 Só afirma o que ESTA corrida mediu. A de vivacidade não abriu as páginas:
                // dizer "Forma OK" ali seria dar por boa uma conferência que não aconteceu.
                $this->info($conferirForma
                    ? "Forma OK — seletores {$this->valor($resultado, 'versaoSeletores')}, custo R$ 0."
                    : 'Origem responde — vivacidade OK, custo R$ 0. (Forma já conferida nesta hora.)');

                continue;
            }

            $quebradas = (array) ($resultado['quebradas'] ?? []);
            $codigo = (string) ($resultado['codigo'] ?? 'DESCONHECIDO');

            Log::warning('Canário do RPA acusou quebra', [
                'alvo' => $alvo,
                'codigo' => $codigo,
                'quebradas' => $quebradas,
                'versao_seletores' => $resultado['versaoSeletores'] ?? null,
            ]);

            // Veredito sobre a forma também encerra o dia — o canário leu a página, e a
            // repescagem repetiria o mesmo aviso sobre a mesma quebra.
            if (in_array($codigo, self::CODIGOS_COM_VEREDITO, true)) {
                $this->marcarFormaAferida($alvo);

                // E encerra a HORA pelo mesmo motivo: a página foi lida. Reler de 10 em 10 min enquanto a
                // quebra não é consertada é pagar banda para receber o mesmo veredito.
                if ($conferirForma) {
                    $this->marcarFormaDaHora($alvo);
                }
            }

            $this->error("Canário FALHOU ({$codigo}): ".(implode(', ', $quebradas) ?: ($resultado['mensagem'] ?? 'sem detalhe')));

            // 🔴 CNDT: a FORMA reprovou (contrato da origem mudou, reCAPTCHA no lugar do desafio) →
            // degrada a fonte JÁ, sem esperar 3 consultas pagas baterem no mesmo contrato quebrado.
            // Volta sozinha quando a janela do disjuntor vence e a próxima consulta/canário reaprova.
            // Sem fallback automático para a revenda (decisão: custa ~16× no pico).
            //
            // 🔴 Falha de ACESSO NÃO abre na primeira, e esta distinção é a correção de 2026-09-07:
            // rodando de 10 em 10 min, cada nó ruim do proxy tirava a CNDT do catálogo por 10 min
            // com o portal intacto. Acesso vai para o STREAK (`RPA_CNDT_FALHAS_PARA_ABRIR`), que é
            // o mesmo tratamento que o provider já dava à mesma falha vinda de uma consulta real.
            $avisar = true;

            // 🔴 O disjuntor por FORMA, genérico. Vale para todo alvo — o `FonteSaudeService` é o
            // breaker que o `FonteRegistry::indisponivel()` consulta, e é por ele que TODA fonte
            // passa, inclusive as que ainda não existem. Abre na primeira: forma quebrada não
            // melhora sozinha, e a próxima consulta sairia errada ou vazia, paga.
            if (RpaCanarioQuebrouAdmin::codigoDeForma($codigo)) {
                foreach (self::ALVOS[$alvo]['fontes'] as $chave) {
                    app(FonteSaudeService::class)->marcarFormaQuebrada($chave, $codigo.($quebradas === [] ? '' : ' — '.implode(', ', $quebradas)));
                }
            }

            // 🔴 O corte é CONJUNTO e independe do alvo do canário: a saída residencial é
            // compartilhada, então o `402` que a CNDT mediu vale igual para TRT15 e TJRJ-2G. Quem
            // sabe a lista é o config (`ProxyResidencial::fontesDependentes()`), não este comando.
            if ($codigo === ProxyResidencial::RECUSA_SEM_SALDO) {
                app(FonteSaudeService::class)->marcarEgressoSemSaldo(
                    (string) ($resultado['mensagem'] ?? 'a saída recusou por falta de saldo')
                );
            }

            if ($alvo === 'cndt') {
                $disjuntor = new CndtDisponibilidade;

                $forma = in_array($codigo, CndtDisponibilidade::CODIGOS_LAYOUT, true);

                $abriu = $forma
                    ? $disjuntor->registrarCanarioReprovado($codigo)
                    : $disjuntor->registrarFalha($codigo);

                $this->comment($abriu
                    ? 'Disjuntor da CNDT ABERTO — a fonte sai do catálogo até reaprovar.'
                    : 'Disjuntor da CNDT segue fechado — falha transitória conta para o streak ('
                        .$disjuntor->falhasSeguidas().' de '.config('rpa.cndt.falhas_para_abrir', 3).').');

                // Enquanto a fonte continua vendendo, não há o que o operador faça — e o canário
                // roda de 10 em 10 min. O log e o exit code guardam a trilha; o e-mail fica para
                // quando a fonte SAI do catálogo, que é quando existe decisão humana.
                $avisar = $abriu;
            }

            if (! $this->option('sem-aviso')) {
                // 🔴 A pendência é do que PAROU DE VENDER — decisão do Felipe, 2026-09-08. O e-mail
                // é empurrado e some na caixa de entrada; o kanban é onde o que precisa de mão
                // humana fica visível até alguém encostar. Fora do gate do e-mail de propósito: a
                // janela anti-repetição de 6 h pode calar o e-mail, e a fonte ter saído do catálogo
                // mesmo assim.
                if ($vendiaAntes && $this->foraDoCatalogo($alvo)) {
                    $this->abrirPendencia($rotulo, $codigo, $quebradas);
                }

                if ($avisar) {
                    $this->avisar($alvo, $rotulo, $codigo, $quebradas, $resultado);
                }
            }

            $pior = self::FAILURE;
        }

        return $pior;
    }

    /**
     * A fonte deste alvo está fora do catálogo agora?
     *
     * Cada alvo tem o SEU disjuntor: `cndt` o próprio ({@see CndtDisponibilidade}), `onr` o do
     * contêiner ({@see RpaDisponibilidade}, que só o fluxo da Pesquisa Prévia observa). Reusar um
     * para o outro faria um sucesso da CNDT fechar o disjuntor do ONR.
     */
    private function foraDoCatalogo(string $alvo): bool
    {
        // O gate genérico primeiro: é o que responde "esta fonte está à venda?" para o produto
        // inteiro, e é onde a quebra de forma passou a ser publicada.
        foreach (self::ALVOS[$alvo]['fontes'] as $chave) {
            if (app(FonteRegistry::class)->indisponivel($chave)) {
                return true;
            }
        }

        // Depois os disjuntores PRÓPRIOS do alvo, que gateiam pelo `pronta()` da fonte e não pelo
        // registry — cada alvo tem o seu (reusar um para o outro faria um sucesso da CNDT fechar o
        // disjuntor do ONR).
        return $alvo === 'cndt'
            ? (new CndtDisponibilidade)->degradada()
            : ! app(RpaDisponibilidade::class)->disponivel();
    }

    /**
     * Uma linha no kanban do operador quando a fonte sai do catálogo.
     *
     * 🔴 UMA pendência aberta por alvo, atualizada em vez de duplicada: o canário da CNDT roda de
     * dez em dez minutos e a janela do disjuntor é de dez — uma linha por saída encheria o kanban
     * do mesmo ruído que a janela de 6 h do e-mail existe para evitar.
     *
     * O texto é curto de propósito: título com o alvo e a causa, três linhas de nota. Quem quiser a
     * história abre o e-mail, que é o documento.
     *
     * @param  list<string>  $quebradas
     */
    private function abrirPendencia(string $rotulo, string $codigo, array $quebradas): void
    {
        try {
            // `criado_por` é NOT NULL: a pendência nasce no nome do primeiro admin, o mesmo grupo
            // que recebe o e-mail. Não há usuário de máquina neste schema.
            $admin = \App\Models\User::where('is_admin', true)->orderBy('id')->first();

            if ($admin === null) {
                return;
            }

            // 🔴 O código fica na NOTA, nunca no título. Com ele no título a chave de deduplicação
            // vira (alvo, código): a mesma fonte saindo hoje por `ORIGEM_INDISPONIVEL` e amanhã por
            // `FORMA_INESPERADA` abriria DUAS linhas para uma fonte só parada — que é exatamente o
            // acúmulo que esta dedup existe para impedir.
            $titulo = self::tituloPendencia($rotulo);

            $nota = implode("\n", array_filter([
                'Detectado pelo `rpa:canario` em '.HoraBr::agora().". Código: {$codigo}. A fonte parou de vender.",
                $quebradas === [] ? null : 'Checagens quebradas: '.implode(', ', $quebradas).'.',
                RpaCanarioQuebrouAdmin::acaoPara($rotulo, $codigo, curta: true),
                // Só a degradação transitória volta sozinha. Contrato quebrado espera mão humana —
                // prometer o contrário faria o operador deixar a fonte parada esperando por nada.
                in_array($codigo, CndtDisponibilidade::CODIGOS_LAYOUT, true)
                    ? 'Não volta sozinha: o disjuntor reabre a fonte em minutos, e ela quebra de novo até o conserto.'
                    : 'Volta sozinha quando uma corrida do canário ou uma consulta passar.',
            ]));

            $aberta = AdminPendencia::abertas()->where('titulo', $titulo)->first();

            if ($aberta !== null) {
                $aberta->update(['nota' => $nota, 'lembrar_em' => now()]);
                $this->comment('Pendência do admin atualizada (já havia uma aberta para este alvo).');

                return;
            }

            AdminPendencia::create([
                'titulo' => $titulo,
                'nota' => $nota,
                // Fonte fora do catálogo é de hoje: nasce vencida, no topo da fila do operador.
                'lembrar_em' => now(),
                'status' => AdminPendencia::STATUS_ABERTA,
                'criado_por' => $admin->id,
            ]);

            $this->comment('Pendência aberta em /app/admin/pendencias.');
        } catch (\Throwable $e) {
            // Mesma regra do aviso: registrar a pendência nunca pode derrubar o canário.
            Log::warning('Falha ao abrir pendência do canário', ['erro' => $e->getMessage()]);
        }
    }

    /**
     * O título é a CHAVE de deduplicação da pendência — quem abre e quem fecha têm de calcular o
     * mesmo. Enquanto a string estava escrita só no ramo que abre, fechar exigiria repeti-la, e a
     * primeira mudança de rótulo deixaria linhas órfãs abertas para sempre.
     */
    private static function tituloPendencia(string $rotulo): string
    {
        return "Canário: {$rotulo} saiu do catálogo";
    }

    /**
     * A fonte voltou a vender: a pendência que anunciou a saída não descreve mais nada.
     *
     * 🔴 Fechar é do canário porque a CAUSA se resolveu sozinha — origem que voltou, proxy
     * recarregado. Para o que exige mão humana (forma quebrada) isto nunca dispara, porque a fonte
     * não volta a vender sem o conserto: o gate é o estado REAL do catálogo, não o código da falha.
     * Em 2026-09-19 a #32 seguia aberta dizendo "CNDT saiu do catálogo" com a CNDT vendendo havia
     * horas — kanban com linha falsa perde o sinal, que é a doença do doc desatualizado.
     *
     * Idempotente de propósito: roda em toda corrida verde e só escreve quando há linha aberta.
     * Assim uma transição perdida (deploy no meio, worker reciclado) se conserta na corrida seguinte
     * em vez de deixar a linha para sempre.
     */
    private function resolverPendencia(string $rotulo): void
    {
        try {
            $aberta = AdminPendencia::abertas()
                ->where('titulo', self::tituloPendencia($rotulo))
                ->first();

            if ($aberta === null) {
                return;
            }

            $aberta->update([
                'status' => AdminPendencia::STATUS_RESOLVIDA,
                'nota' => trim((string) $aberta->nota)
                    ."\n\n[".HoraBr::agora().'] Resolvida pelo `rpa:canario`: a corrida passou e a fonte voltou ao catálogo.',
            ]);

            $this->comment('Pendência do admin resolvida — a fonte voltou a vender.');
        } catch (\Throwable $e) {
            // Mesma regra de sempre: o kanban nunca derruba o canário.
            Log::warning('Falha ao resolver pendência do canário', ['erro' => $e->getMessage()]);
        }
    }

    /** @param array<string, mixed> $resultado */
    private function tabela(array $resultado): void
    {
        $linhas = [];
        foreach ((array) ($resultado['checagens'] ?? []) as $c) {
            $linhas[] = [
                ($c['ok'] ?? false) ? 'ok' : 'QUEBROU',
                (string) ($c['nome'] ?? '?'),
                $this->escalar($c['esperado'] ?? null),
                $this->escalar($c['obtido'] ?? null),
            ];
        }

        if ($linhas === []) {
            // "container" não serve para os dois: a CNDT fala HTTP direto com o TST desde 2026-09-05,
            // e é justamente ela que cai aqui quando a origem não responde e não há forma a medir.
            $this->warn('Nenhuma checagem foi medida: '.($resultado['mensagem'] ?? 'sem mensagem'));

            return;
        }

        $this->table(['', 'Checagem', 'Esperado', 'Obtido'], $linhas);
    }

    /** @param array<string, mixed> $resultado */
    private function avisar(string $alvo, string $rotulo, string $codigo, array $quebradas, array $resultado): void
    {
        // Janela entre avisos: portal fora do ar por meio dia não pode virar 12 e-mails idênticos —
        // é assim que o operador aprende a filtrar justamente o canal do alerta real.
        $janela = (int) config('rpa.canario.janela_aviso_minutos', 360);
        $chave = "rpa:canario:aviso:{$alvo}";

        if ($janela > 0 && Cache::has($chave)) {
            $this->comment('Aviso suprimido: já houve um nas últimas '.$janela.' min.');

            return;
        }

        try {
            $admins = \App\Models\User::where('is_admin', true)->get();
            if ($admins->isEmpty()) {
                return;
            }

            Notification::send($admins, new RpaCanarioQuebrouAdmin(
                alvo: $rotulo,
                codigo: $codigo,
                quebradas: $quebradas,
                versaoSeletores: (string) ($resultado['versaoSeletores'] ?? '?'),
                comprovante: (string) (($resultado['comprovante']['imagem'] ?? null) ?? ''),
            ));

            if ($janela > 0) {
                Cache::put($chave, true, $janela * 60);
            }
        } catch (\Throwable $e) {
            // O aviso nunca pode derrubar o canário: ficar sem e-mail é ruim, perder o diagnóstico
            // que já está na saída do comando é pior.
            Log::warning('Falha ao avisar admin sobre o canário do RPA', ['erro' => $e->getMessage()]);
        }
    }

    private function escalar(mixed $v): string
    {
        return match (true) {
            is_bool($v) => $v ? 'true' : 'false',
            $v === null => '—',
            is_scalar($v) => (string) $v,
            default => (string) json_encode($v, JSON_UNESCAPED_UNICODE),
        };
    }

    /** @param array<string, mixed> $r */
    private function valor(array $r, string $chave): string
    {
        return $this->escalar($r[$chave] ?? null);
    }
}
