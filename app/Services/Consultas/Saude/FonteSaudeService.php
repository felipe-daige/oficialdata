<?php

namespace App\Services\Consultas\Saude;

use App\Models\FonteSaudeEvento;
use App\Models\IntegracaoStatus;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\ProxyResidencial;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Breaker de disponibilidade por FONTE. Spec: docs/plataforma/camada-consultas/saude-fontes.md.
 *
 * Observa toda resposta do provedor e decide se a fonte continua à venda. É uma das DUAS
 * funcionalidades do desenho — a outra (pendura/reteste, escopo de uma consulta) é independente:
 * uma falha isolada já pendura e retesta com a fonte 100% operacional, sem passar por aqui.
 *
 * Regra de ouro: o sinal primário é `header.billable`, não o código. `billable=true` significa que
 * alguém do outro lado respondeu — a origem está viva e o problema é do dado do alvo, então NÃO
 * vota. Só vota a falha que o provedor não faturou.
 *
 * Estado dos votos vive no cache (driver `database`, compartilhado entre workers); o estado
 * PUBLICADO vive em `integracao_statuses`, que é a fonte única de status do produto.
 */
class FonteSaudeService
{
    /**
     * Prefixo do motivo escrito pelo canário. É o que permite à corrida verde reabrir só o que ela
     * mesma derrubou — sem isto não há como distinguir "forma quebrada" de "origem recusando
     * chamada paga", e as duas moram na mesma coluna.
     */
    public const MOTIVO_CANARIO = 'Canário: ';

    public const MOTIVO_SESSAO = 'Sessão: ';

    /**
     * Prefixo do motivo escrito quando a MENSALIDADE do provedor venceu. Mesma função do prefixo
     * do canário, e pelo mesmo motivo: pagar a fatura reabre só o que a fatura derrubou — uma
     * fonte que já estava fora por falha real da origem continua fora.
     */
    public const MOTIVO_MENSALIDADE = 'Mensalidade: ';

    /**
     * Prefixo do motivo escrito quando a SAÍDA RESIDENCIAL recusou por falta de saldo. Mesma
     * função dos outros dois prefixos: recarregar reabre só o que a falta de saldo derrubou — uma
     * fonte que já estava fora por forma quebrada continua fora.
     */
    public const MOTIVO_EGRESSO = 'Saída residencial: ';

    /**
     * Prefixo do motivo escrito quando o bot do Skynet pediu captcha. Resolver o captcha reabre só
     * o que o captcha derrubou ({@see \App\Services\Telegram\VerificacaoSkynet}).
     */
    public const MOTIVO_VERIFICACAO = 'Verificação humana: ';

    /**
     * Mapa chave => ['status','origem'] memoizado NO PROCESSO, por cima do cache de 30 s.
     *
     * Estático de propósito: `FonteRegistry::indisponivel()` resolve o serviço com `app()` a cada
     * pergunta, então um memo de instância nunca seria reusado. Invalidado por `esquecerMemo()`.
     *
     * @var array<string, array{status: string, origem: string}>|null
     */
    private static ?array $memoEstados = null;

    /** Status de resposta que provam que a origem respondeu (mesmo negando o dado). */
    private const STATUS_ORIGEM_VIVA = ['sucesso', 'nao_encontrado', 'indeterminado'];

    /**
     * Registra o desfecho de UMA chamada ao provedor.
     *
     * @param  string  $fonte  chave canônica da fonte (ex.: 'cnd_federal')
     * @param  string  $alvo  documento do alvo (CPF/CNPJ em dígitos) — usado só para deduplicar
     *                        votos por alvo distinto; é hasheado antes de ir para o cache.
     */
    public function registrar(string $fonte, RespostaProvider $resp, string $alvo): void
    {
        if (! (bool) config('consultas.saude.ativo', true)) {
            return;
        }

        // Guard de teste do provider: nenhuma chamada externa aconteceu, então não há o que julgar.
        if ($resp->status === 'nao_aplicavel') {
            return;
        }

        // 🔴 NEUTRO: `202` é pedido ACEITO, sem desfecho. A Pesquisa Prévia só enfileira no
        // `consultar()` — quem fala com o ONR é outro job, e o resultado chega pela entrega. Como
        // voto, cada corrida de 3 pedidos publicava `degradado`, e nada vinha reabrir: a fonte
        // ficou degradada de 09/10 a 20/10/2026 com pedido respondido no meio. Também não é
        // sucesso — aceitar na nossa fila não prova que a origem entrega.
        if ($resp->status === 'retry' && $resp->httpCode === 202) {
            return;
        }

        // 🔴 NEUTRO, e de propósito nem voto nem sucesso: o provider PROVOU que a origem atendeu,
        // mas recusando o ALVO — e isso não diz nada sobre a nossa capacidade de ENTREGAR.
        //
        // Não vota porque senão três documentos com dígito verificador ruim tiram a fonte da venda
        // para a base inteira (CNDT, 2026-09-14: 3 alvos em 3 segundos, e a sonda rodiziando os
        // mesmos 5 alvos manteve a fonte fora o dia todo).
        //
        // E não conta como sucesso porque reabrir exige prova de ENTREGA: deixar um "CPF inválido"
        // fechar o breaker devolveria à venda uma origem que pode estar de pé e mesmo assim sem
        // emitir nada. Quem reabre é o primeiro desfecho entregue de verdade.
        //
        // 🔴 O gatilho é o STATUS, não a declaração do provider — e essa é a correção de 2026-09-15.
        // Enquanto dependeu de `origemRespondeu`, a regra valia só para quem se lembrasse de
        // declarar: dos 9 providers que emitem `erro_participante`, UM declarava. `cadastro`
        // (minhareceita) ficou 31 h fora da venda porque 4 documentos inválidos voltaram `400` às
        // 04:00 de 14/09 e o breaker leu recusa de alvo como origem morta.
        //
        // `erro_participante` é neutro nos DOIS mundos possíveis: ou a origem julgou o alvo (e
        // então está viva), ou nós recusamos antes de chamar (e então não se mediu nada). Nenhum
        // dos dois é evidência de queda. `origemRespondeu` continua valendo para o que o status
        // sozinho não expressa — ver `RpaCndtProvider::DOCUMENTO_RECUSADO`.
        //
        // 🔴 A flag só neutraliza o que NÃO é entrega. PDPJ, PJe, Projudi, TJPA e SPU afirmam
        // `origemRespondeu` também no sucesso; tratado como neutro, o sucesso nunca reabria a
        // fonte, e 31 fontes de processos ficaram `degradado` de novembro a 15/12/2026
        // respondendo normal. Entrega (sucesso, nada consta, indeterminado) segue para baixo.
        $entregou = in_array($resp->status, self::STATUS_ORIGEM_VIVA, true);
        if (($resp->origemRespondeu === true && ! $entregou) || $resp->status === 'erro_participante') {
            return;
        }

        // BEST-EFFORT, sem exceção para cima. Este método roda DEPOIS da chamada paga ao provedor,
        // dentro do try do job: uma falha aqui (banco indisponível, lock, constraint) seria
        // capturada lá como erro 'interno', o resultado viraria null e `ehFalhaEstornavel()` nunca
        // rodaria — o cliente pagaria a consulta, não receberia o dado E não seria estornado.
        // Telemetria nunca pode custar dinheiro ao cliente.
        try {
            if ($this->origemRespondeu($resp)) {
                $this->registrarSucesso($fonte);

                return;
            }

            $this->registrarFalha($fonte, $alvo, $resp->httpCode, $resp->billable);
        } catch (\Throwable $e) {
            Log::warning('Falha ao registrar saúde da fonte (ignorada)', [
                'fonte' => $fonte,
                'codigo' => $resp->httpCode,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * A origem respondeu? Sucesso, "nada consta" (612) e "indeterminado" (611) são RESPOSTAS —
     * a origem está de pé. Falha faturada também prova que alguém respondeu (o provedor só fatura
     * o que entregou), e nesse caso o que não bate é o dado do alvo, não a disponibilidade.
     *
     * 🔴 E a palavra do PROVIDER vem antes das duas. `billable` só sabe responder isto para quem
     * compra a chamada; robô próprio devolve `billable=false` mesmo quando a origem atendeu e
     * recusou o ALVO, e o breaker lia esse `false` como queda. Em 2026-09-14 três CNPJs com dígito
     * verificador ruim tiraram a CNDT da venda para a base inteira em 3 segundos. Quem tem a prova
     * de que a origem falou é o provider — ver {@see RespostaProvider::$origemRespondeu}.
     */
    private function origemRespondeu(RespostaProvider $resp): bool
    {
        return in_array($resp->status, self::STATUS_ORIGEM_VIVA, true) || $resp->foiFaturada();
    }

    /** Sucesso zera votos e reabre a fonte (se quem a fechou foi o breaker). */
    private function registrarSucesso(string $fonte): void
    {
        $this->zerarVotos($fonte);
        $this->publicar($fonte, IntegracaoStatus::STATUS_OPERACIONAL, null);
    }

    /**
     * Descarta os votos acumulados. Chamado no sucesso e quando o admin devolve a fonte ao controle
     * automático — sem zerar, a fonte reabriria e o breaker a fecharia de novo no tick seguinte com
     * evidência velha.
     */
    public function zerarVotos(string $fonte): void
    {
        Cache::forget($this->chaveVotos($fonte));
    }

    private function registrarFalha(string $fonte, string $alvo, int $codigo, ?bool $billable): void
    {
        $votos = $this->votarComLock($fonte, $alvo, $codigo);

        $this->marcarCooldown($fonte, $alvo);

        FonteSaudeEvento::create([
            'chave' => $fonte,
            'tipo' => FonteSaudeEvento::TIPO_FALHA,
            'codigo' => $codigo,
            'billable' => $billable,
            'alvo_hash' => $this->hashAlvo($alvo),
            'alvo_mascarado' => $this->mascarar($alvo),
        ]);

        [$estado, $motivo] = $this->avaliar($fonte, $votos, $codigo);

        if ($estado !== null && $this->piora($fonte, $estado)) {
            $this->publicar($fonte, $estado, $motivo);
        }
    }

    /**
     * Gravidade dos estados, para responder "isto é piora?". `operacional` fica de fora porque
     * falha nenhuma leva a ele — só sucesso.
     */
    private const GRAVIDADE = [
        IntegracaoStatus::STATUS_OPERACIONAL => 0,
        IntegracaoStatus::STATUS_DEGRADADO => 1,
        IntegracaoStatus::STATUS_FORA => 2,
    ];

    /**
     * O estado que a falha apurou é PIOR que o publicado?
     *
     * 🔴 Falha só piora status, nunca melhora — e sem esta trava ela melhorava. `avaliar()` pesa
     * duas evidências independentes (alvos distintos na janela curta, streak consecutivo na
     * longa); quando os votos de alvo envelhecem além dos 10 min e só o streak sobra, ela devolve
     * `degradado` — e a fonte que estava `fora` SUBIA de volta por causa de mais uma falha.
     *
     * O estrago não é o rótulo: `degradado` continua vendendo, e a falha seguinte publicava `fora`
     * de novo, o que conta como "saiu da venda" e REARMA o e-mail ao operador. Em 2026-09-14 a
     * CNDT fez esse ciclo 4 vezes num dia — mesma queda, quatro avisos, e o operador treinado a
     * ignorar o canal. Quem melhora status é sucesso, e só ele.
     */
    private function piora(string $fonte, string $estado): bool
    {
        $atual = $this->linhasMemo()[$fonte]['status']
            ?? IntegracaoStatus::where('chave', $fonte)->value('status');

        if ($atual === null) {
            return true;
        }

        return (self::GRAVIDADE[$estado] ?? 0) > (self::GRAVIDADE[$atual] ?? 0);
    }

    /**
     * Máscara do documento para a trilha do admin: 3 primeiros + 2 últimos dígitos.
     *
     * O operador precisa responder "é sempre o mesmo alvo ou são alvos diferentes?" — é essa a
     * distinção que abre o breaker. Mascarar só o final NÃO serve: em CNPJ o sufixo é quase sempre
     * `0001` + DV, então três empresas distintas apareciam como `•••0191` idênticos e a trilha
     * dizia o oposto da verdade. O início (raiz) é o que distingue, e 5 dígitos de 14 não
     * identificam ninguém.
     */
    private function mascarar(string $alvo): string
    {
        $digitos = preg_replace('/[^0-9]/', '', $alvo) ?: '';

        if ($digitos === '') {
            return '-';
        }

        if (strlen($digitos) <= 5) {
            return str_repeat('•', strlen($digitos));
        }

        return substr($digitos, 0, 3).'•••'.substr($digitos, -2);
    }

    /**
     * Limiar EFETIVO da fonte: override do admin (jsonb `limiares`) sobre o global do config.
     * Nenhum limiar é constante de código — regra dura da spec.
     */
    private function limiar(string $fonte, string $chave, int $padrao): int
    {
        $global = (int) config("consultas.saude.{$chave}", $padrao);
        $override = $this->limiaresPorFonte()[$fonte][$chave] ?? null;

        return $override === null ? $global : (int) $override;
    }

    /** @return array<string, array<string, mixed>> */
    private function limiaresPorFonte(): array
    {
        return Cache::remember(
            IntegracaoStatus::CACHE_KEY_LIMIARES,
            30,
            fn () => IntegracaoStatus::query()
                ->whereNotNull('limiares')
                ->pluck('limiares', 'chave')
                ->map(fn ($v) => (array) $v)
                ->all(),
        );
    }

    /**
     * Grava o voto sob lock: dois workers falhando na mesma fonte ao mesmo tempo fariam
     * read-modify-write concorrente e um dos votos sumiria — justamente o voto que faltava
     * para abrir o breaker.
     *
     * @return array<string, array{em: int, codigo: int}>
     */
    private function votarComLock(string $fonte, string $alvo, int $codigo): array
    {
        $chave = $this->chaveVotos($fonte);
        $lock = Cache::lock("fonte_saude:lock:{$fonte}", 5);

        try {
            $lock->block(3);
        } catch (\Throwable) {
            // Não conseguir o lock não pode derrubar a consulta do cliente: perde-se um voto,
            // não a resposta. O próximo alvo que falhar refaz a conta.
            return [];
        }

        try {
            $votos = (array) Cache::get($chave, []);
            $agora = time();

            // O voto é por ALVO: a 20ª tentativa do mesmo CNPJ sobrescreve a 1ª em vez de somar.
            // É isto que impede spam (ou um único alvo problemático) de derrubar a fonte.
            $votos[$this->hashAlvo($alvo)] = ['em' => $agora, 'codigo' => $codigo];

            $votos = $this->podar($votos, $agora);

            // Contador de falhas CONSECUTIVAS: sobrevive ao dedup por alvo, porque é ele que
            // cobre a fonte de baixo tráfego (mesmo alvo falhando 3x seguidas ainda é sinal).
            $consecutivas = (int) ($votos['_consecutivas']['n'] ?? 0);
            $votos['_consecutivas'] = ['n' => $consecutivas + 1, 'em' => $agora];

            Cache::put($chave, $votos, $this->janelaMaxima() + 60);

            return $votos;
        } finally {
            $lock->release();
        }
    }

    /**
     * Descarta votos fora da janela máxima. Sem poda o cache viraria histórico e a contagem de
     * "alvos distintos em 10 min" incluiria falha de ontem.
     *
     * @param  array<string, mixed>  $votos
     * @return array<string, mixed>
     */
    private function podar(array $votos, int $agora): array
    {
        $limite = $agora - $this->janelaMaxima();

        foreach ($votos as $chave => $voto) {
            if ((int) ($voto['em'] ?? 0) < $limite) {
                unset($votos[$chave]);
            }
        }

        return $votos;
    }

    /**
     * Decide o estado a partir dos votos. Retorna `[null, null]` quando não há evidência suficiente
     * para mexer no status (o caso comum: falha isolada numa fonte saudável).
     *
     * @param  array<string, mixed>  $votos
     * @return array{0: ?string, 1: ?string}
     */
    private function avaliar(string $fonte, array $votos, int $codigoAtual): array
    {
        $agora = time();

        // Permanente (602/603): slug removido do catálogo ou serviço não habilitado na conta. Não
        // se cura por sonda, então nem espera juntar alvos — abre na primeira ocorrência.
        if (in_array($codigoAtual, (array) config('consultas.saude.codigos_permanentes', []), true)) {
            return [
                IntegracaoStatus::STATUS_FORA,
                "Código {$codigoAtual} (permanente): endpoint indisponível na conta do provedor. Não se recupera sozinho, exige ação do admin.",
            ];
        }

        $janelaFora = $this->limiar($fonte, 'janela_fora_segundos', 600);
        $recentes = $this->votosDeAlvo($votos, $agora - $janelaFora);

        $codigosOrigemFora = (array) config('consultas.saude.codigos_origem_fora', [615]);
        $doOrigemFora = array_filter($recentes, fn ($v) => in_array((int) $v['codigo'], $codigosOrigemFora, true));

        $minutos = (int) round($janelaFora / 60);

        // O provedor dizendo "origem oficial fora do ar" (615) não precisa do 3º alvo para provar.
        $limiteOrigemFora = (int) config('consultas.saude.alvos_para_fora_origem_fora', 2);
        if (count($doOrigemFora) >= $limiteOrigemFora) {
            return [
                IntegracaoStatus::STATUS_FORA,
                count($doOrigemFora)." alvos distintos com código de origem fora do ar em {$minutos} min.",
            ];
        }

        $limiteFora = $this->limiar($fonte, 'alvos_para_fora', 3);
        if (count($recentes) >= $limiteFora) {
            return [
                IntegracaoStatus::STATUS_FORA,
                count($recentes)." alvos distintos falharam em {$minutos} min (códigos ".$this->resumoCodigos($recentes).').',
            ];
        }

        // Baixo tráfego: nenhum sucesso e N falhas seguidas na janela longa. Aqui o mesmo alvo
        // conta — é o único jeito de a fonte pouco consultada não ficar vendendo morta.
        $janelaDegradado = $this->limiar($fonte, 'janela_degradado_segundos', 3600);
        $consecutivas = (int) ($votos['_consecutivas']['n'] ?? 0);
        $desde = (int) ($votos['_consecutivas']['em'] ?? 0);
        $limiteDegradado = $this->limiar($fonte, 'falhas_para_degradado', 3);

        if ($consecutivas >= $limiteDegradado && $desde >= $agora - $janelaDegradado) {
            return [
                IntegracaoStatus::STATUS_DEGRADADO,
                "{$consecutivas} falhas consecutivas sem nenhum sucesso em ".(int) round($janelaDegradado / 60).' min.',
            ];
        }

        return [null, null];
    }

    /**
     * Votos de ALVO (descarta as chaves de controle, ex. `_consecutivas`) dentro da janela.
     *
     * @param  array<string, mixed>  $votos
     * @return array<string, array{em: int, codigo: int}>
     */
    private function votosDeAlvo(array $votos, int $desde): array
    {
        return array_filter(
            $votos,
            fn ($voto, $chave) => ! str_starts_with((string) $chave, '_') && (int) ($voto['em'] ?? 0) >= $desde,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @param array<string, array{em: int, codigo: int}> $votos */
    private function resumoCodigos(array $votos): string
    {
        return implode('/', array_map(fn ($v) => (string) $v['codigo'], array_values($votos)));
    }

    /**
     * Publica o estado em `integracao_statuses` — a fonte única de status do produto.
     *
     * Respeita a precedência: linha FIXADA pelo admin (`fixado_ate` no futuro) ou escrita à mão
     * (`origem = 'manual'`) não é tocada pelo breaker. Sem isso a máquina reverteria a decisão do
     * operador no tick seguinte, e o admin passaria o dia brigando com ela.
     *
     * Fonte sem linha em `integracao_statuses` é ignorada em silêncio: o catálogo é do seeder, e
     * criar linha aqui inventaria integração que ninguém cadastrou.
     */
    private function publicar(string $fonte, string $estado, ?string $motivo): void
    {
        // Curto-circuito no CAMINHO QUENTE: `registrar()` roda a cada fonte consultada e o desfecho
        // dominante é sucesso numa fonte que já está operacional — sem isto, um lote de 10 fontes
        // × N alvos faria 10N SELECTs só para concluir que nada mudou. O mapa é memoizado e
        // invalidado em `IntegracaoStatus::saved`, então não fica obsoleto.
        $atual = $this->linhasMemo()[$fonte] ?? null;
        if ($atual !== null
            && $atual['status'] === $estado
            && $atual['origem'] === IntegracaoStatus::ORIGEM_AUTO) {
            return;
        }

        $linha = IntegracaoStatus::where('chave', $fonte)->first();

        if ($linha === null || ! $linha->aceitaEscritaAutomatica($estado)) {
            return;
        }

        if ($linha->status === $estado && $linha->origem === IntegracaoStatus::ORIGEM_AUTO) {
            return; // Nada mudou — não sujar `updated_at` nem o log a cada falha.
        }

        $anterior = $linha->status;

        $linha->forceFill([
            'status' => $estado,
            'origem' => IntegracaoStatus::ORIGEM_AUTO,
            'motivo_auto' => $motivo,
            'detectado_em' => now(),
            'atualizado_por' => null,
        ])->save();

        // Só registra na trilha quando o STATUS mudou de fato. Uma linha `manual` que segue
        // operacional é devolvida ao controle automático sem mudar de estado (visto no smoke real
        // de 2026-08-05, em `cnd_federal`): gravar "operacional->operacional" polui a trilha que o
        // operador lê para entender o que derrubou a fonte.
        if ($anterior !== $estado) {
            FonteSaudeEvento::create([
                'chave' => $fonte,
                'tipo' => FonteSaudeEvento::TIPO_TRANSICAO,
                'status_de' => $anterior,
                'status_para' => $estado,
                'motivo' => $motivo,
            ]);
        }

        Log::info('Saúde da fonte alterada', [
            'fonte' => $fonte,
            'de' => $anterior,
            'para' => $estado,
            'origem' => IntegracaoStatus::ORIGEM_AUTO,
            'motivo' => $motivo,
        ]);

        // Só a saída de VENDA avisa o operador. `degradado` continua vendendo — mandar e-mail de
        // instabilidade transitória treinaria o operador a ignorar o canal, e aí o aviso que
        // importa passa batido junto.
        if ($estado === IntegracaoStatus::STATUS_FORA && $anterior !== IntegracaoStatus::STATUS_FORA) {
            $this->avisarAdmin($linha, (string) $motivo);
        }

        // 🔴 O retorno fecha o ciclo, e o gatilho é a FLAG de "eu te avisei", nunca o estado de
        // onde a linha veio. Duas razões: a fonte pode voltar por `degradado` (é o caminho da
        // expiração de evidência), e queda que nunca foi anunciada não pode gerar um "voltou"
        // órfão — o operador receberia a alta de uma internação que não soube que houve.
        if ($estado === IntegracaoStatus::STATUS_OPERACIONAL) {
            $this->avisarRetorno($linha);
        }
    }

    /**
     * A fonte saiu da venda — decide ENTRE ALARMAR AGORA e confirmar primeiro.
     *
     * 🔴 A transição sozinha não sabe dizer se houve incidente. Medido em 2026-09-15 sobre os 7
     * episódios de `fora` já fechados da base: um durou 18 s e os outros seis duraram 19 min, 2,5 h,
     * 3 h, 3,8 h, 4 h e 13 h. Nada nunca se curou entre 18 s e 19 min — logo, ESPERAR É O
     * CLASSIFICADOR. No instante da queda ninguém sabe qual dos dois é; alguns minutos depois, o
     * próprio estado da linha responde.
     *
     * O que motivou: o `bcb_valores_receber` caiu e voltou em 18 s (3 alvos de UM lote paralelo
     * tomaram `609` — código de retry — antes de a escada do job ter chance), e o operador recebeu
     * um e-mail de incidente sobre uma fonte que já estava vendendo quando ele abriu a caixa.
     *
     * Permanente (602/603) NÃO espera: não se cura por tempo nenhum e o e-mail é a ação.
     */
    private function avisarAdmin(IntegracaoStatus $linha, string $motivo): void
    {
        if (str_contains($motivo, 'permanente')) {
            $this->enviarAvisoDeSaida($linha->chave, $motivo);

            return;
        }

        $atraso = (int) config('consultas.saude.aviso_admin_atraso_minutos', 5);

        if ($atraso <= 0) {
            $this->enviarAvisoDeSaida($linha->chave, $motivo);

            return;
        }

        // Dedupe do AGENDAMENTO, separado do throttle do envio de propósito. Se a piscada
        // consumisse a janela de 6 h do throttle, uma queda real 10 min depois sairia calada —
        // exatamente o aviso que o mecanismo existe para preservar.
        $chaveAgendado = "fonte_saude:aviso-agendado:{$linha->chave}";

        if (Cache::has($chaveAgendado)) {
            return;
        }

        Cache::put($chaveAgendado, true, ($atraso * 60) + 60);

        \App\Jobs\ConfirmarFonteForaJob::dispatch($linha->chave, $motivo)
            ->delay(now()->addMinutes($atraso));
    }

    /**
     * Confirmação vencida: a fonte AINDA está fora? Só então o e-mail sai.
     *
     * Chamado pelo {@see \App\Jobs\ConfirmarFonteForaJob}. Devolve `true` quando avisou — é o que o
     * job registra no log para a queda ficar auditável mesmo quando o desfecho é o silêncio.
     */
    public function confirmarSaida(string $fonte, string $motivo): bool
    {
        if ($this->estado($fonte) !== IntegracaoStatus::STATUS_FORA) {
            return false; // Voltou sozinha dentro do atraso: não houve incidente a relatar.
        }

        return $this->enviarAvisoDeSaida($fonte, $motivo);
    }

    /**
     * Envia o aviso de saída. Best-effort e com THROTTLE por fonte: uma origem que oscila (cai,
     * volta, cai) mandaria um e-mail a cada ciclo e o canal viraria ruído.
     */
    private function enviarAvisoDeSaida(string $fonte, string $motivo): bool
    {
        $janela = (int) config('consultas.saude.aviso_admin_janela_minutos', 360);
        $chaveThrottle = "fonte_saude:aviso:{$fonte}";

        $lock = Cache::lock("fonte_saude:aviso-lock:{$fonte}", 120);
        $adquirido = false;
        try {
            $adquirido = $lock->get();
            if (! $adquirido || ($janela > 0 && Cache::has($chaveThrottle))) {
                return false;
            }
            $linha = IntegracaoStatus::where('chave', $fonte)->first();

            if ($linha === null || $linha->status !== IntegracaoStatus::STATUS_FORA) {
                return false;
            }

            $admins = \App\Models\User::where('is_admin', true)->get();
            if ($admins->isEmpty()) {
                return false;
            }

            $permanente = str_contains($motivo, 'permanente');
            $pendencias = \App\Models\ConsultaPendencia::aguardando()->where('fonte', $fonte);

            // Pela caixa, não direto: fontes que caem juntas (proxy sem saldo, provedor fora) saem num
            // e-mail só. Ver `AvisosFonteAgrupados` — foram ~40 e-mails em 2026-09-28.
            app(AvisosFonteAgrupados::class)->enfileirar(AvisosFonteAgrupados::SAIDA, [
                'chave' => $fonte,
                'nome' => $linha->nome,
                'motivo' => $motivo,
                'permanente' => $permanente,
                'pendencias' => (clone $pendencias)->count(),
                'valor_retido' => (float) (clone $pendencias)->sum('valor_retido'),
            ]);

            if ($janela > 0) {
                Cache::put($chaveThrottle, true, $janela * 60);
            }

            // Marca de "eu te avisei", com o INSTANTE da queda: é o que autoriza o "voltou" e o que
            // permite dizer quanto tempo a fonte ficou fora. Guarda data, não booleano — o tempo
            // fora é a informação que responde "isso foi grave?" sem abrir a tela.
            Cache::forever(
                $this->chaveAlertado($fonte),
                Cache::get($this->chaveAlertado($fonte)) ?? ($linha->detectado_em ?? now())->toIso8601String(),
            );

            return true;
        } catch (\Throwable $e) {
            // Mesmo motivo do try/catch de `registrar()`: isto roda depois de uma chamada paga.
            Log::warning('Falha ao avisar admin sobre fonte indisponível', [
                'fonte' => $fonte,
                'erro' => $e->getMessage(),
            ]);

            return false;
        } finally {
            if ($adquirido) {
                $lock->release();
            }
        }
    }

    /**
     * A fonte voltou a vender e a saída dela chegou a ser anunciada: fecha o ciclo.
     *
     * Limpa o throttle junto, de propósito: ciclo fechado é assunto encerrado, e a PRÓXIMA queda
     * merece ser anunciada na hora em vez de esbarrar no resto de uma janela de 6 h.
     */
    private function avisarRetorno(IntegracaoStatus $linha): void
    {
        $chaveAlertado = $this->chaveAlertado($linha->chave);
        if (! Cache::has($chaveAlertado)) {
            return;
        }
        $lock = Cache::lock("fonte_saude:aviso-lock:{$linha->chave}", 120);
        $adquirido = false;
        try {
            $adquirido = $lock->get();
            $desde = Cache::get($chaveAlertado);
            if (! $adquirido || $desde === null
                || $linha->fresh()?->status !== IntegracaoStatus::STATUS_OPERACIONAL) {
                return;
            }

            $admins = \App\Models\User::where('is_admin', true)->get();
            if ($admins->isEmpty()) {
                return;
            }

            app(AvisosFonteAgrupados::class)->enfileirar(AvisosFonteAgrupados::RETORNO, [
                'chave' => $linha->chave,
                'nome' => $linha->nome,
                'fora_desde' => \Illuminate\Support\Carbon::parse($desde)->toIso8601String(),
            ]);
            Cache::forget($chaveAlertado);
            Cache::forget("fonte_saude:aviso:{$linha->chave}");
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar admin sobre retorno da fonte', [
                'fonte' => $linha->chave,
                'erro' => $e->getMessage(),
            ]);
        } finally {
            if ($adquirido) {
                $lock->release();
            }
        }
    }

    /** Lembretes e retornos pendentes no sweep existente; não altera status, preço ou gate. */
    public function revisarAvisos(): void
    {
        if (! (bool) config('consultas.saude.ativo', true)) {
            return;
        }

        app(AvisosFonteAgrupados::class)->reagendarPendentes();
        foreach (IntegracaoStatus::query()->where('origem', IntegracaoStatus::ORIGEM_AUTO)
            ->whereIn('status', [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_OPERACIONAL])->cursor() as $linha) {
            if ($linha->status === IntegracaoStatus::STATUS_OPERACIONAL) {
                $this->avisarRetorno($linha);
            } elseif ($linha->detectado_em !== null && $linha->detectado_em->lte(now()->subMinutes(
                max(1, (int) config('consultas.saude.aviso_admin_atraso_minutos', 5)),
            ))) {
                $this->confirmarSaida($linha->chave, (string) $linha->motivo_auto);
            }
        }
        Log::info('Revisão de avisos de saúde concluída', ['em' => now()->toIso8601String()]);
    }

    /** Marca de "a saída desta fonte foi anunciada ao operador" — guarda o instante da queda. */
    public function chaveAlertado(string $fonte): string
    {
        return "fonte_saude:alertado:{$fonte}";
    }

    /**
     * A fonte está disponível para VENDER/consultar agora? Lida pelo gate de seleção e pelo job.
     * `degradado` continua vendendo (com aviso) — só `fora`/`manutencao` bloqueiam.
     */
    /**
     * O canário reprovou a FORMA da origem: a fonte sai da venda na PRIMEIRA, sem esperar consulta
     * paga descobrir.
     *
     * 🔴 Entra por aqui, e não por um disjuntor próprio do alvo, porque este é o breaker que
     * {@see \App\Services\Consultas\FonteRegistry::indisponivel()} consulta — o ponto único por
     * onde TODA fonte passa, inclusive as que ainda não existem. Um disjuntor por alvo teria de ser
     * ligado à mão em cada fonte nova, e foi exatamente esse fio faltando que deixou a Pesquisa
     * Prévia vendendo com o portal do ONR quebrado até 2026-09-08.
     *
     * Sinal local de sessão/processo derruba na primeira ocorrência, sem consultar a origem.
     * Não toma posse de bloqueios existentes: só a própria causa pode reabrir depois.
     */
    public function marcarSessaoCaida(string $fonte, string $motivo): void
    {
        $linha = IntegracaoStatus::where('chave', $fonte)->first();
        if ($linha === null || in_array($linha->status, [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_MANUTENCAO], true)) {
            return; // Preservar também decisão manual sem pin e quedas por outras causas.
        }

        $this->publicar($fonte, IntegracaoStatus::STATUS_FORA, self::MOTIVO_SESSAO.$motivo);
    }

    /** Sessão recuperada só reabre o que a própria vigilância derrubou. */
    public function reabrirSeDerrubadaPelaSessao(string $fonte): void
    {
        $linha = IntegracaoStatus::where('chave', $fonte)->first();
        if ($linha === null || $linha->status !== IntegracaoStatus::STATUS_FORA
            || $linha->origem !== IntegracaoStatus::ORIGEM_AUTO
            || ! str_starts_with((string) $linha->motivo_auto, self::MOTIVO_SESSAO)) {
            return;
        }

        $this->publicar($fonte, IntegracaoStatus::STATUS_OPERACIONAL, 'Sessão e processos dependentes recuperados.');
    }

    /** Canário de forma reprovado tira da venda na primeira ocorrência, sem voto por alvo. */
    public function marcarFormaQuebrada(string $fonte, string $motivo): void
    {
        $this->publicar($fonte, IntegracaoStatus::STATUS_FORA, self::MOTIVO_CANARIO.$motivo);
    }

    /**
     * Corrida verde do canário: reabre APENAS o que o canário derrubou.
     *
     * 🔴 A checagem do motivo é a peça inteira. O canário mede FORMA, não entrega: reabrir uma
     * fonte que está `fora` por falha PAGA real (3 alvos distintos com `billable=false`) devolveria
     * à venda uma origem que está recusando chamada — e quem descobriria seria o cliente, pagando.
     */
    /**
     * A assinatura do provedor venceu: a fonte sai da venda na PRIMEIRA ocorrência.
     *
     * 🔴 Não passa por voto e não espera alvos distintos, porque não há o que medir: a origem
     * respondeu, e respondeu que não vai atender mais ninguém até a fatura ser paga. Esperar três
     * alvos distintos aqui seria cobrar mais duas pessoas para confirmar o que a primeira resposta
     * já disse por extenso.
     *
     * O prefixo no motivo é o que permite {@see reabrirSeDerrubadaPelaMensalidade()} devolver à
     * venda exatamente estas — e só estas.
     */
    public function marcarMensalidadeVencida(string $fonte, string $motivo): void
    {
        $this->publicar($fonte, IntegracaoStatus::STATUS_FORA, self::MOTIVO_MENSALIDADE.$motivo);
    }

    /** Captcha do bot pendente: sai da venda na primeira ocorrência, como a mensalidade. */
    public function marcarVerificacaoPendente(string $fonte, string $motivo): void
    {
        $this->publicar($fonte, IntegracaoStatus::STATUS_FORA, self::MOTIVO_VERIFICACAO.$motivo);
    }

    /** Captcha resolvido: reabre APENAS o que o captcha derrubou. */
    public function reabrirSeDerrubadaPelaVerificacao(string $fonte): void
    {
        $linha = IntegracaoStatus::where('chave', $fonte)->first();

        if ($linha === null
            || $linha->status !== IntegracaoStatus::STATUS_FORA
            || ! str_starts_with((string) $linha->motivo_auto, self::MOTIVO_VERIFICACAO)) {
            return;
        }

        $this->zerarVotos($fonte);
        $this->publicar($fonte, IntegracaoStatus::STATUS_OPERACIONAL, 'Captcha do bot resolvido.');
    }

    /**
     * Mensalidade paga: reabre APENAS o que a mensalidade derrubou.
     *
     * Gêmeo de {@see reabrirSeDerrubadaPeloCanario()} — pagar a fatura prova que o plano voltou,
     * nunca que uma origem que estava fora por falha própria voltou junto.
     */
    public function reabrirSeDerrubadaPelaMensalidade(string $fonte): void
    {
        $linha = IntegracaoStatus::where('chave', $fonte)->first();

        if ($linha === null
            || $linha->status !== IntegracaoStatus::STATUS_FORA
            || ! str_starts_with((string) $linha->motivo_auto, self::MOTIVO_MENSALIDADE)) {
            return;
        }

        // Os votos acumulados durante o bloqueio são do plano vencido, não da origem: sem zerar,
        // a fonte reabriria e o breaker a fecharia de novo no primeiro tick com evidência velha.
        $this->zerarVotos($fonte);
        $this->publicar($fonte, IntegracaoStatus::STATUS_OPERACIONAL, 'Mensalidade do provedor renovada.');
    }

    /**
     * A saída residencial recusou por falta de saldo: TODAS as fontes que dependem dela saem da
     * venda, na PRIMEIRA ocorrência.
     *
     * 🔴 Não passa por voto e não espera alvos distintos, pelo mesmo motivo de
     * {@see marcarMensalidadeVencida()}: não há o que medir. O `402` não é nó ruim nem azar de
     * volta — todo nó devolve o mesmo, porque o que acabou é a nossa conta de tráfego. Esperar três
     * alvos seria deixar mais duas pessoas baterem numa saída que já respondeu, por extenso, que
     * não atende ninguém.
     *
     * 🔴 E derruba as IRMÃS, não só quem mediu. A saída é compartilhada: se a CNDT levou `402`, o
     * TRT15 e o TJRJ-2G estão mortos pelo mesmo motivo — deduzir isso é seguro, e esperar cada uma
     * tropeçar sozinha é cobrar ou pendurar consulta por uma causa já conhecida. Em 2026-09-18 só a
     * CNDT tinha canário; as outras duas ficaram vendendo 19 h com a saída no chão.
     */
    public function marcarEgressoSemSaldo(string $motivo): void
    {
        $dependentes = ProxyResidencial::fontesDependentes();

        foreach ($dependentes as $fonte) {
            $this->publicar($fonte, IntegracaoStatus::STATUS_FORA, self::MOTIVO_EGRESSO.$motivo);
        }

        // 🔴 Fonte sem linha em `integracao_statuses` é INVISÍVEL ao breaker: `publicar()` devolve
        // cedo e o corte não acontece — calado. Em 2026-09-19 eram 29 de 240 fontes nessa situação,
        // e uma delas (`tjrj_eproc_segundo_grau`) depende justamente desta saída: o corte prometia
        // quatro e entregava três. Consertar o cadastro não é trabalho deste método; fingir que
        // cortou, também não.
        $semLinha = array_values(array_diff(
            $dependentes,
            IntegracaoStatus::whereIn('chave', $dependentes)->pluck('chave')->all(),
        ));

        if ($semLinha !== []) {
            Log::warning('Saída residencial sem saldo: fontes dependentes sem linha em integracao_statuses, continuam à venda', [
                'fontes' => $semLinha,
            ]);
        }
    }

    /**
     * A saída voltou a responder: reabre APENAS o que a falta de saldo derrubou.
     *
     * 🔴 A checagem do prefixo é a peça inteira, e ela se apoia numa propriedade do
     * {@see publicar()}: uma fonte que JÁ estava `fora` por outro motivo não teve o motivo
     * reescrito pelo corte da saída (o curto-circuito devolve antes). Então ela não carrega este
     * prefixo, e a recarga não a devolve à venda — que é o desejado: o saldo voltou, a forma
     * quebrada dela não.
     */
    public function reabrirSeDerrubadaPeloEgresso(): void
    {
        foreach (ProxyResidencial::fontesDependentes() as $fonte) {
            $linha = IntegracaoStatus::where('chave', $fonte)->first();

            if ($linha === null
                || $linha->status !== IntegracaoStatus::STATUS_FORA
                || ! str_starts_with((string) $linha->motivo_auto, self::MOTIVO_EGRESSO)) {
                continue;
            }

            // Os votos acumulados durante o bloqueio são da saída morta, não da origem.
            $this->zerarVotos($fonte);
            $this->publicar($fonte, IntegracaoStatus::STATUS_OPERACIONAL, 'Saída residencial voltou a responder.');
        }
    }

    public function reabrirSeDerrubadaPeloCanario(string $fonte): void
    {
        $linha = IntegracaoStatus::where('chave', $fonte)->first();

        if ($linha === null
            || $linha->status !== IntegracaoStatus::STATUS_FORA
            || ! str_starts_with((string) $linha->motivo_auto, self::MOTIVO_CANARIO)) {
            return;
        }

        $this->publicar($fonte, IntegracaoStatus::STATUS_OPERACIONAL, 'A forma da origem voltou a conferir.');
    }

    /**
     * Devolve à venda toda fonte presa em `fora` com evidência VENCIDA. Retorna quantas soltou.
     *
     * 🔴 A fonte podia ficar presa PARA SEMPRE, e isso não era hipótese: `cadastro` (minhareceita)
     * passou 31 h fora da venda a partir de 14/09 04:00. Quem reabre é o primeiro sucesso, mas
     * estando `fora` o gate impede a chamada — e o único mecanismo que reabre é o reteste de
     * `consulta_pendencias`, que estava vazio para ela. Sem tráfego não há prova, e sem prova não
     * há reabertura: um laço fechado sobre si mesmo.
     *
     * A saída é coerência com o próprio breaker: ele DECIDE com janelas de 10 e 60 min, então
     * sustentar um veredito com prova de ontem contradiz o desenho. Vencido o prazo, a linha volta
     * para `degradado` — que VENDE, com aviso — e o próximo tráfego real decide de novo. Custa zero
     * chamada agendada, e é por isso que não existe sonda: sondar fonte paga queima dinheiro para
     * descobrir o que o primeiro cliente descobriria de graça.
     *
     * 🔴 Só expira queda decidida por VOTO ACUMULADO, porque só ela tem evidência com validade.
     * Ficam de fora, e cada uma por um motivo próprio:
     *  - `permanente` (602/603) — o endpoint não existe na conta; devolver à venda é vender o que
     *    não se pode entregar (é o caso vivo do `tse_processos`, fora desde 10/09 com razão).
     *  - {@see MOTIVO_CANARIO} — forma quebrada não melhora com o tempo; quem reabre é o canário.
     *  - {@see MOTIVO_MENSALIDADE} — o plano do provedor não se paga sozinho.
     */
    public function expirarEvidencia(): int
    {
        $minutos = (int) config('consultas.saude.evidencia_expira_minutos', 120);

        if ($minutos <= 0) {
            return 0;
        }

        $linhas = IntegracaoStatus::query()
            ->where('status', IntegracaoStatus::STATUS_FORA)
            ->where('origem', IntegracaoStatus::ORIGEM_AUTO)
            ->where('detectado_em', '<=', now()->subMinutes($minutos))
            ->get();

        $soltas = 0;

        foreach ($linhas as $linha) {
            $motivo = (string) $linha->motivo_auto;

            if (str_contains($motivo, 'permanente')
                || str_starts_with($motivo, self::MOTIVO_CANARIO)
                || str_starts_with($motivo, self::MOTIVO_MENSALIDADE)
                || str_starts_with($motivo, self::MOTIVO_SESSAO)
                // 🔴 Tráfego pré-pago não se recarrega sozinho — devolver à venda em 120 min só
                // faria o cliente descobrir o zero de novo, e a fonte piscaria a cada janela.
                || str_starts_with($motivo, self::MOTIVO_EGRESSO)) {
                continue;
            }

            // Os votos que a derrubaram são da janela vencida. Sem zerar, a linha voltaria e o
            // breaker a fecharia no próximo tick com a mesma prova velha — o operador brigando
            // com a máquina, que é o defeito que `zerarVotos()` existe para evitar.
            $this->zerarVotos($linha->chave);

            $this->publicar(
                $linha->chave,
                IntegracaoStatus::STATUS_DEGRADADO,
                "Evidência de {$minutos} min venceu sem sinal novo, devolvida à venda para o próximo tráfego decidir.",
            );

            $soltas++;
        }

        return $soltas;
    }

    public function disponivel(string $fonte): bool
    {
        if (! (bool) config('consultas.saude.ativo', true)) {
            return true;
        }

        $status = $this->estado($fonte);

        return ! in_array($status, [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_MANUTENCAO], true);
    }

    /**
     * Fechada À MÃO (`fora`/`manutencao` com `origem = manual`): decisão humana, como a pausa por env.
     * Vale mesmo com o breaker desligado e para o insumo gratuito; só um admin reabre
     * (`IntegracaoStatusEditor::automatizar`). Suspensão de 20/10/2026: TJTO certidões e CETESB.
     */
    public function fechadaAMao(string $fonte): bool
    {
        $linha = $this->linhasMemo()[$fonte] ?? null;

        return $linha !== null && $linha['origem'] === IntegracaoStatus::ORIGEM_MANUAL
            && in_array($linha['status'], [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_MANUTENCAO], true);
    }

    /** Estado publicado da fonte (default `operacional` quando não há linha cadastrada). */
    public function estado(string $fonte): string
    {
        return $this->estados()[$fonte] ?? IntegracaoStatus::STATUS_OPERACIONAL;
    }

    /**
     * Mapa chave => status de TODAS as integrações, memoizado por request. O gate de seleção
     * consulta dezenas de fontes ao montar a vitrine; uma query por fonte seria N+1 na tela mais
     * pesada do produto.
     *
     * @return array<string, string>
     */
    public function estados(): array
    {
        return array_map(fn ($l) => $l['status'], $this->linhasMemo());
    }

    /**
     * Mapa chave => ['status','origem'], memoizado. Guarda a ORIGEM junto porque o curto-circuito
     * de `publicar()` precisa saber se a linha já está sob controle automático.
     *
     * @return array<string, array{status: string, origem: string}>
     */
    private function linhasMemo(): array
    {
        // 🔴 O memo de PROCESSO existe porque o cache é `database`: `Cache::remember` continua sendo
        // uma linha LIDA por chamada, e `estado()` é perguntado uma vez por fonte em toda vitrine.
        // Montar o canvas de uma investigação grande fazia 105 dessas leituras — sozinhas, um terço
        // das queries da tela (medido em 2026-08-29, investigação 20).
        //
        // Não fica obsoleto porque quem invalida o cache invalida este junto: `IntegracaoStatus`
        // chama `esquecerMemo()` no mesmo `saved`/`deleted` que faz o `Cache::forget`, e `publicar()`
        // escreve por esse mesmo model. A janela é a de sempre — 30 s de cache entre processos.
        if (self::$memoEstados !== null) {
            return self::$memoEstados;
        }

        return self::$memoEstados = Cache::remember(
            IntegracaoStatus::CACHE_KEY_ESTADOS,
            30,
            fn () => IntegracaoStatus::query()
                ->get(['chave', 'status', 'origem'])
                ->mapWithKeys(fn ($l) => [$l->chave => [
                    'status' => (string) $l->status,
                    'origem' => (string) $l->origem,
                ]])
                ->all(),
        );
    }

    /**
     * Larga o memo de processo. Chamado pelo `IntegracaoStatus` a cada escrita — sem isto, um
     * worker (que vive horas) congelaria o estado das fontes no que ele era ao subir, e o breaker
     * pararia de valer justamente onde as consultas rodam.
     */
    public static function esquecerMemo(): void
    {
        self::$memoEstados = null;
    }

    /**
     * O par (fonte, alvo) está em cooldown? Evita que o mesmo alvo re-chame o provedor logo após
     * falhar — a nova tentativa não traria resultado diferente e queimaria worker (e, em fonte
     * faturada, dinheiro).
     */
    public function emCooldown(string $fonte, string $alvo): bool
    {
        if (! (bool) config('consultas.saude.ativo', true)) {
            return false;
        }

        return Cache::has($this->chaveCooldown($fonte, $alvo));
    }

    private function marcarCooldown(string $fonte, string $alvo): void
    {
        $segundos = $this->limiar($fonte, 'cooldown_alvo_segundos', 300);
        if ($segundos > 0) {
            Cache::put($this->chaveCooldown($fonte, $alvo), true, $segundos);
        }
    }

    /** Maior das janelas — define até quando um voto ainda é relevante. */
    private function janelaMaxima(): int
    {
        return max(
            (int) config('consultas.saude.janela_fora_segundos', 600),
            (int) config('consultas.saude.janela_degradado_segundos', 3600),
        );
    }

    private function chaveVotos(string $fonte): string
    {
        return "fonte_saude:votos:{$fonte}";
    }

    private function chaveCooldown(string $fonte, string $alvo): string
    {
        return "fonte_saude:cooldown:{$fonte}:".$this->hashAlvo($alvo);
    }

    /** O alvo é dado pessoal e só serve para deduplicar — o cache guarda o hash, não o documento. */
    private function hashAlvo(string $alvo): string
    {
        if (preg_match('/^tecnico:[a-f0-9]{64}$/D', $alvo)) {
            return substr(sha1($alvo), 0, 16);
        }

        return substr(sha1(preg_replace('/[^0-9]/', '', $alvo) ?: $alvo), 0, 16);
    }
}
