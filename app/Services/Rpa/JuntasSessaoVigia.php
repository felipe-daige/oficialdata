<?php

namespace App\Services\Rpa;

use App\Models\User;
use App\Notifications\JuntaSessaoCaiuAdmin;
use App\Services\Clearance\CertificadoDigitalService;
use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Estado das sessões das JUNTAS mantidas vivas pelo navegador, e quem acorda o operador.
 *
 * O keep-alive roda no `rpa-1` (`docker/rpa/ferramentas/govbr-manter.mjs`) e relata a cada ciclo em
 * `POST /api/rpa/juntas/sessao`. Ele não manda aviso nenhum: quem decide avisar é este serviço, pelo
 * mesmo e-mail + Telegram dos outros avisos do RPA, com a mesma lista de admins.
 *
 * 🔴 Contexto medido em 2026-09-23/24: a sessão do gov.br morre em ~90 min e ping não a renova; a da
 * APLICAÇÃO sobrevive se mantida viva. Quando ela cai de vez, só login humano pelo VNC resolve — e
 * sem este aviso ninguém fica sabendo até um cliente pedir certidão e ela não sair.
 *
 * Vigia cada alvo independentemente: sessão, falha técnica persistente, silêncio e batimentos
 * dos atendentes. Deduplica por causa e repete lembretes; só sinal positivo encerra o incidente.
 */
class JuntasSessaoVigia
{
    /** Chave do catálogo do `govbr-encadear.mjs` → rótulo para o operador. */
    public const JUNTAS = [
        'jucees' => 'JUCEES (ES)', 'jucetins' => 'JUCETINS (TO)', 'jucern' => 'JUCERN (RN)',
        'jucep' => 'JUCEP (PB)', 'juceg' => 'JUCEG (GO)', 'jucepi' => 'JUCEPI (PI)',
        'jucer' => 'JUCER (RO)', 'juceal' => 'JUCEAL (AL)', 'jucepar' => 'JUCEPAR (PR)',
        'jucema' => 'JUCEMA (MA)', 'jucese' => 'JUCESE (SE)', 'jucemg' => 'JUCEMG (MG)',
        'jucisrs' => 'JUCISRS (RS)', 'jucisdf' => 'JUCIS (DF)', 'jucemat' => 'JUCEMAT (MT)',
        'jucems' => 'JUCEMS (MS)', 'jucec' => 'JUCEC (CE)', 'jucea' => 'JUCEA (AM)', 'jucap' => 'JUCAP (AP)',
        // Não é junta, mas vive do MESMO keep-alive gov.br (`govbr-manter.mjs`) e cai do mesmo jeito:
        // o CCC da SVRS, que atende a fonte `ccc_ie` (IE de qualquer UF). 2026-09-24.
        'ccc' => 'CCC · Inscrição Estadual (SVRS)',
        // Idem: o eProcesso da SIT, que emite a `mte_certidao_debitos` sem fallback. 2026-09-28.
        'mte' => 'MTE · Certidão de Débitos Trabalhistas (eProcesso SIT)',
        'pdpjprocessos' => 'PDPJ · consulta de processos',
        'pdpjseeu' => 'PDPJ · consulta criminal SEEU',
        // O ATENDENTE que a busca processual usa (18/11/2026): o `pdpjprocessos` acima é o keep-alive
        // do SSO; este diz se a consulta de fato responde. Caído = PDPJ (6 cards + reservas) fora.
        'pdpj_atendente' => 'PDPJ · atendente da busca processual',
        // Segunda sessão gov.br na mesma fila (Chrome :97, 19/11/2026). Só ela caída = PDPJ segue no ar.
        'pdpj_atendente_reserva' => 'PDPJ · atendente reserva (segunda sessão)',
        // 20/11/2026: vigia do relogin das certidões TJSP/TJSC e saldo do solver de todo relogin gov.br.
        'eproc_relogin' => 'Certidões TJSP/TJSC · vigia do relogin',
        'solver_2captcha' => '2Captcha · saldo para o relogin gov.br',
        'ccc_atendente' => 'CCC · processo atendente',
        'mte_atendente' => 'MTE · processo atendente',
        'cib_atendente' => 'CIB do imóvel · processo atendente',
        'sigef_atendente' => 'SIGEF · processo atendente',
        'eproc_transporte' => 'eproc · processo de transporte',
        'tjto_atendente' => 'TJTO · processo atendente',
        'tjto_1g' => 'TJTO · acesso público do 1º grau',
        'tjto_2g' => 'TJTO · acesso público do 2º grau',
        'certificado_a1' => 'Certificado A1 de sistema',
        'onr' => 'ONR · sessão mantida',
        // Sessão por CERTIFICADO A1 (PJe Office), não gov.br — ver `CatalogoSessoes`. Inscrita em
        // 06/11/2026: o ES só tem acervo logado, então a queda desta sessão é a diferença entre
        // responder e não responder processo do ES.
        'pjetjes' => 'PJe TJES · acervo e processos do ES',
        'eproc_tjsp' => 'TJSP · sessão de certidões eproc',
        'eproc_tjsc' => 'TJSC · sessão de certidões eproc',
        'eproc_tjms' => 'TJMS · sessão de certidões eproc',
    ];

    /** Estados que o `govbr-manter.mjs` emite. */
    public const ESTADOS = ['VIVO', 'INICIANDO', 'CAIU', 'SEM_CHROME', 'BLOQUEADO', 'ERRO_REDE', 'TRAVADA', 'INDEFINIDO', 'PROCESSO_PARADO', 'ACESSO_RECUSADO', 'CERTIFICADO_VENCIDO', 'CERTIFICADO_A_VENCER', 'CERTIFICADO_INVALIDO', 'CONTRATO_ALTERADO', 'AUTENTICACAO_RECUSADA', 'CONFIGURACAO_INVALIDA'];

    /** Preserva o catálogo/API legado; canários públicos entram localmente no MESMO vigia. */
    public static function catalogo(): array
    {
        return self::JUNTAS + array_map(fn ($alvo) => $alvo['rotulo'], CanariosHttpPublicos::catalogo());
    }

    /** Desconexão do Chrome não comprova perda da sessão; a mensagem explica essa diferença. */
    public const QUEDA = ['CAIU', 'SEM_CHROME'];

    /** Keep-alive roda a cada 5 min; 20 sem relato = ele parou. */
    public const SILENCIO_MINUTOS = 20;

    /**
     * Alvos que o keep-alive deixou de manter DE PROPÓSITO (06/12/2026): JUCEES e JUCESE não estão à venda e dependem de
     * login humano diário (decisão do Felipe: paradas até alguém querer vender); o `ccc` virou o atendente do `rpa-1`,
     * que reabre a própria sessão e é vigiado por `ccc_atendente`. Ficam no catálogo para o histórico e saem da
     * vigilância: o silêncio deles não é queda nem gera lembrete. JUCEMG saiu em 07/12/2026 (Felipe): sem fonte à venda,
     * e o relogin dela gastava o teto mensal dos relogins que as fontes vendidas usam.
     */
    public const FORA_DA_VIGILANCIA = ['jucees', 'jucese', 'jucemg', 'ccc'];

    /** Falha técnica persistente pede intervenção, sem afirmar que a sessão expirou. */
    public const FALHA_MINUTOS = 20;

    /** O DataJud é retestado de hora em hora: 2 h são três leituras seguidas com falha. */
    public const FALHA_DATAJUD_MINUTOS = 120;

    /** Queda do DataJud como um todo: `motivos` (motivo => quando avisou) e `alvos` que passaram por ela. */
    private const INCIDENTE_DATAJUD = 'rpa:juntas:incidente-datajud';

    /** Lembrete dos canários públicos (`http_*`). */
    public const LEMBRETE_MINUTOS = 360;

    /**
     * Lembrete de sessões, atendentes e certificado: 1× por dia. A cada 6 h eram 12 avisos iguais por
     * ciclo desde o reboot de 17/10, e o do TJTO se perdeu no meio (docs/plataforma/rpa/sessoes-logadas.md).
     */
    public const LEMBRETE_SESSAO_MINUTOS = 1440;

    /** Batimentos existentes: inscrever só componentes observados, sem criar sessões. */
    private const PROCESSOS = [
        'ccc_atendente' => ['arquivo' => 'rpa/ccc/status.json', 'segundos' => 90],
        'mte_atendente' => ['arquivo' => 'rpa/mte/status.json', 'segundos' => 90],
        // Desde 19/10/2026 o keep-alive do MTE mora no próprio atendente (visita `/Certidao/Emitir`
        // a cada 10 min, `--renovar-s`), e o `manter` antigo não fala com o Chrome logado (aberto
        // sem porta de automação). A `sessao` que o atendente CONFERIU é o sinal da sessão.
        'mte' => ['arquivo' => 'rpa/mte/status.json', 'segundos' => 90, 'sessao' => true],
        // CIB (22/12/2026): só o batimento. Sessão EXPIRADA é o estado de repouso, porque o atendente reloga quando chega pedido.
        'cib_atendente' => ['arquivo' => 'rpa/cib/status.json', 'segundos' => 90],
        'sigef_atendente' => ['arquivo' => 'rpa/sigef/fila/status.json', 'segundos' => 45, 'raiz_app' => true],
        'eproc_transporte' => ['arquivo' => 'rpa/eproc-transporte/status.json', 'segundos' => 180],
        'tjto_atendente' => ['arquivo' => 'rpa/tjto/status.json', 'segundos' => 360],
        // Batimento a cada 2 min com sonda no nosso CNPJ; `sessao` é o que a sonda conferiu.
        'pdpj_atendente' => ['arquivo' => 'rpa/pdpj/status.json', 'segundos' => 300, 'sessao' => true],
        'pdpj_atendente_reserva' => ['arquivo' => 'rpa/pdpj/status-reserva.json', 'segundos' => 300, 'sessao' => true],
        'eproc_relogin' => ['arquivo' => 'rpa/eproc-relogin/status.json', 'segundos' => 900],
        // `rpa:saldo-solver` de hora em hora; `ok` falso = saldo abaixo de R$ 5 ou chave recusada.
        'solver_2captcha' => ['arquivo' => 'rpa/solver/status.json', 'segundos' => 7200, 'sinal' => 'ok'],
        'tjto_1g' => ['arquivo' => 'rpa/tjto/status.json', 'segundos' => 360, 'sinal' => 'graus.1'],
        'tjto_2g' => ['arquivo' => 'rpa/tjto/status.json', 'segundos' => 360, 'sinal' => 'graus.2'],
    ];

    /** Ausência inicial de sessão não inscreve uma integração nunca mantida. */
    public function registrarManutencao(string $alvo, ?string $estado): void
    {
        if ($estado === null && ! Cache::has("rpa:juntas:estado:{$alvo}")) {
            return;
        }
        $this->registrar([$alvo => ['estado' => $estado ?? 'CAIU']]);
    }

    /**
     * @param  array<string, array{estado: string, reentrou?: bool}>  $alvos
     * @return list<string> juntas que acabaram de cair (e foram avisadas)
     */
    public function registrar(array $alvos, bool $avisar = true): array
    {
        $caidas = [];
        $espelho = $this->lerEspelho('rpa/canarios-publicos/status.json');
        $publicos = [];

        foreach ($alvos as $junta => $relato) {
            if (! isset(self::catalogo()[$junta]) || ! in_array($relato['estado'] ?? null, self::ESTADOS, true)) {
                continue;
            }

            $estado = $relato['estado'];
            $anterior = (array) Cache::get("rpa:juntas:estado:{$junta}", []);
            if ($anterior === [] && isset($espelho[$junta])) {
                $anterior = ['estado' => $espelho[$junta]['estado'] ?? null,
                    'em' => $espelho[$junta]['ultimaLeitura'] ?? null,
                    'falha_desde' => $espelho[$junta]['falhaDesde'] ?? null];
            }
            $publico = str_starts_with($junta, 'http_');
            if ($publico && $estado === 'INICIANDO' && $anterior !== []) {
                continue; // reinscrição/cache limpo não rejuvenesce a medição ou apaga sua falha.
            }
            $inicioFalha = $publico && ($anterior['estado'] ?? null) === 'INICIANDO'
                ? now()->toIso8601String() : ($anterior['falha_desde'] ?? now()->toIso8601String());
            // A expectativa de relato não expira junto com a falha. Só VIVO encerra o episódio.
            Cache::forever("rpa:juntas:estado:{$junta}", [
                'estado' => $estado,
                'reentrou' => (bool) ($relato['reentrou'] ?? false),
                'em' => now()->toIso8601String(),
                'falha_desde' => $estado === 'VIVO' ? null : $inicioFalha,
                // Último sinal bom: é a hora real da queda, não a hora em que o vigia percebeu.
                'vivo_em' => $estado === 'VIVO' ? now()->toIso8601String() : ($anterior['vivo_em'] ?? null),
            ]);
            if (str_starts_with($junta, 'http_')) {
                $salvo = Cache::get("rpa:juntas:estado:{$junta}");
                $publicos[$junta] = ['estado' => $estado, 'ultimaLeitura' => $salvo['em'], 'falhaDesde' => $salvo['falha_desde']];
            }

            if ($estado === 'VIVO') {
                Cache::forget("rpa:juntas:avisada:{$junta}"); // marcador legado
            }
        }

        if ($publicos !== []) {
            try {
                Cache::lock('rpa:canarios-publicos:espelho-lock', 10)->block(3, function () use ($publicos) {
                    $arquivo = 'rpa/canarios-publicos/status.json';
                    $disco = Storage::disk('local');
                    $dados = array_replace($this->lerEspelho($arquivo), $publicos);
                    $temporario = $arquivo.'.'.bin2hex(random_bytes(6)).'.tmp';
                    if (! $disco->put($temporario, json_encode($dados, JSON_THROW_ON_ERROR)) || ! $disco->move($temporario, $arquivo)) {
                        throw new \RuntimeException('Espelho não gravado.');
                    }
                });
            } catch (\Throwable) {
                Log::warning('Canários públicos: falha ao persistir espelho; sinais continuam no cache.');
            }
        }

        if ($alvos !== []) {
            // Compatibilidade operacional; não é mais usado para julgar o silêncio dos alvos.
            Cache::forever('rpa:juntas:ultimo_relato', now()->timestamp);
        }

        foreach ($this->verificar($avisar) as $junta => $motivo) {
            if (isset($alvos[$junta]) && in_array($alvos[$junta]['estado'], self::QUEDA, true)) {
                $caidas[] = $junta;
            }
        }

        return $caidas;
    }

    /** Compatibilidade com consumidores anteriores; a decisão agora é individual. */
    public function silencioso(): bool
    {
        return in_array('silencio', $this->verificar(), true);
    }

    /**
     * @return array<string, string> problemas atuais por alvo; semAviso não grava nem deduplica
     */
    public function verificar(bool $avisar = true): array
    {
        $problemas = [];
        $avisos = [];
        $sinaisVenda = [];
        $desdes = [];
        $persistidos = $this->persistidos();
        // O mesmo lock serializa a reserva de avisos entre o endpoint e o scheduler.
        $lock = $avisar ? Cache::lock('rpa:juntas:vigia-lock', 30) : null;
        if ($lock !== null && ! $lock->get()) {
            return $this->verificar(false);
        }

        try {
            $fontesPublicas = CanariosHttpPublicos::fontesPorAlvo(app(\App\Services\Consultas\FonteRegistry::class));
            foreach (self::catalogo() as $junta => $_) {
                if (in_array($junta, self::FORA_DA_VIGILANCIA, true)) {
                    continue;
                }
                if (str_starts_with($junta, 'http_') && (! config('rpa.canario.ativo', true) || ($fontesPublicas[$junta] ?? []) === [])) {
                    continue; // provider próprio deixou de ser selecionado; isto não é recuperação.
                }
                $relato = $this->relatoAtual($junta, $persistidos);
                if ($relato === null) {
                    continue; // ainda não inscrito neste monitor
                }
                $desdes[$junta] = $relato['vivo_em'] ?? $relato['falha_desde'] ?? null;
                if ($avisar) {
                    Cache::forever("rpa:juntas:estado:{$junta}", $relato); // migra o TTL legado
                }
                $em = strtotime($relato['em'] ?? '') ?: 0;
                $desde = strtotime($relato['falha_desde'] ?? $relato['em'] ?? '') ?: 0;
                $estado = $relato['estado'] ?? 'INDEFINIDO';
                $publico = str_starts_with($junta, 'http_');
                $datajud = CanariosHttpPublicos::ehDataJud($junta);
                $silencioMinutos = $publico ? CanariosHttpPublicos::INTERVALO_MINUTOS + self::SILENCIO_MINUTOS : match ($junta) {
                    'onr' => 80, // manutenção horária
                    // Saldo lido de hora em hora (`rpa:saldo-solver`); quem acusa o processo parado é o batimento de 2 h.
                    // Com os 20 min padrão o painel ficava em "problema" uns 40 min de cada hora (07/12/2026).
                    'solver_2captcha' => 130,
                    'eproc_tjsp', 'eproc_tjsc', 'eproc_tjms' => 35, // manutenção a cada 20 min
                    default => self::SILENCIO_MINUTOS,
                };
                $motivo = match (true) {
                    $publico && $estado === 'CONTRATO_ALTERADO' => 'contrato_publico',
                    $publico && $estado === 'AUTENTICACAO_RECUSADA' => 'autenticacao_publica',
                    $publico && $estado === 'CONFIGURACAO_INVALIDA' => 'configuracao_publica',
                    $publico && now()->timestamp - $em >= $silencioMinutos * 60 => 'silencio_canario',
                    $publico && $estado === 'INICIANDO' => null, // inscrição não é medição com falha.
                    $publico && $estado !== 'VIVO' && now()->timestamp - $desde >= ($datajud ? self::FALHA_DATAJUD_MINUTOS : self::FALHA_MINUTOS) * 60 => 'falha_publica',
                    $estado === 'PROCESSO_PARADO' => 'processo_parado',
                    $estado === 'ACESSO_RECUSADO' => 'acesso_recusado',
                    str_starts_with($estado, 'CERTIFICADO_') => strtolower($estado),
                    now()->timestamp - $em >= $silencioMinutos * 60 => 'silencio',
                    $estado === 'CAIU' => 'caiu',
                    $estado === 'SEM_CHROME' => 'sem_chrome',
                    // Público tem o próprio prazo, acima: não cai aqui antes dele.
                    ! $publico && $estado !== 'VIVO' && now()->timestamp - $desde >= self::FALHA_MINUTOS * 60 => 'falha_tecnica',
                    default => null,
                };
                $sinaisVenda[$junta] = $motivo ?? ($estado !== 'VIVO' ? 'aguardando_sinal_positivo' : null);
                if (in_array($junta, ['mte_atendente', 'ccc_atendente'], true)
                    && ($relato['sessao'] ?? null) === 'EXPIRADA') {
                    $sinaisVenda[$junta] = 'sessao_expirada';
                }
                if ($motivo === null) {
                    if ($avisar && $estado === 'VIVO' && Cache::has("rpa:juntas:incidente:{$junta}")) {
                        if ($datajud) {
                            $this->encerrarIncidente($junta); // o estado é do índice; o aviso é da família
                        } else {
                            $avisos['recuperou'][] = $junta;
                        }
                    }

                    continue;
                }
                $problemas[$junta] = $motivo;
                $incidente = Cache::get("rpa:juntas:incidente:{$junta}", []);
                if ($datajud) {
                    if ($avisar && ($incidente['motivo'] ?? null) !== $motivo) {
                        $this->abrirIncidente($junta, $motivo, $desdes[$junta]);
                    }

                    continue;
                }
                if ($avisar && (($incidente['motivo'] ?? null) !== $motivo
                    || now()->timestamp - ($incidente['em'] ?? 0) >= (str_starts_with($junta, 'http_') ? self::LEMBRETE_MINUTOS : self::LEMBRETE_SESSAO_MINUTOS) * 60)) {
                    $avisos[$motivo][] = $junta;
                }
            }
            if ($avisar) {
                $this->sincronizarVenda($sinaisVenda);
            }
            foreach ($avisos as $motivo => $juntas) {
                if ($this->avisar($juntas, $motivo)) {
                    foreach ($juntas as $junta) {
                        $motivo === 'recuperou' ? $this->encerrarIncidente($junta) : $this->abrirIncidente($junta, $motivo, $desdes[$junta] ?? null);
                    }
                }
            }
            if ($avisar) {
                $this->avisarDataJud($problemas);
            }
        } finally {
            $lock?->release();
        }

        return $problemas;
    }

    /** Troca de motivo no mesmo episódio (silêncio → processo parado) conserva o início. */
    private function abrirIncidente(string $alvo, string $motivo, ?string $desde): void
    {
        $incidente = (array) Cache::get("rpa:juntas:incidente:{$alvo}", []);
        Cache::forever("rpa:juntas:incidente:{$alvo}", ['motivo' => $motivo, 'em' => now()->timestamp, 'desde' => $incidente['desde'] ?? $desde]);
    }

    private function encerrarIncidente(string $alvo): void
    {
        $incidente = (array) Cache::get("rpa:juntas:incidente:{$alvo}", []);
        $desde = $incidente['desde'] ?? null;
        Cache::forever("rpa:juntas:ultima_queda:{$alvo}", [
            'desde' => $desde,
            'ate' => now()->toIso8601String(),
            'motivo' => $incidente['motivo'] ?? 'desconhecido',
            'minutos' => $desde !== null ? (int) round((now()->timestamp - (strtotime($desde) ?: now()->timestamp)) / 60) : null,
        ]);
        Cache::forget("rpa:juntas:incidente:{$alvo}");
    }

    /**
     * Um aviso por queda do DataJud, não por tribunal: os índices caem e voltam em horas diferentes, e
     * cada virada era uma mensagem (140 a 180 por dia, medido no log de 13/11 a 03/12/2026). Cada índice
     * guarda o próprio incidente para o painel. Motivo novo (chave recusada, contrato mudado) avisa na
     * hora; o lembrete é diário; a volta só sai quando nenhum índice tem incidente aberto, e só um VIVO
     * fecha incidente.
     *
     * @param  array<string, string>  $problemas  alvo => motivo
     */
    private function avisarDataJud(array $problemas): void
    {
        $porMotivo = [];
        foreach ($problemas as $alvo => $motivo) {
            if (CanariosHttpPublicos::ehDataJud($alvo)) {
                $porMotivo[$motivo][] = $alvo;
            }
        }
        $abertos = [];
        foreach (array_filter(array_keys(CanariosHttpPublicos::catalogo()), CanariosHttpPublicos::ehDataJud(...)) as $alvo) {
            if (($incidente = Cache::get("rpa:juntas:incidente:{$alvo}")) !== null) {
                $abertos[$incidente['motivo'] ?? ''] = true;
            }
        }
        $antes = (array) Cache::get(self::INCIDENTE_DATAJUD, []);
        if ($abertos === []) {
            if ($antes !== [] && $this->avisar($antes['alvos'], 'recuperou')) {
                Cache::forget(self::INCIDENTE_DATAJUD);
            }

            return;
        }
        // Motivo que não existe mais em índice nenhum sai da conta: se voltar, avisa de novo.
        $avisados = array_intersect_key($antes['motivos'] ?? [], $abertos);
        $alvos = $antes['alvos'] ?? [];
        foreach ($porMotivo as $motivo => $lista) {
            if (now()->timestamp - ($avisados[$motivo] ?? 0) >= self::LEMBRETE_SESSAO_MINUTOS * 60 && $this->avisar($lista, $motivo)) {
                $avisados[$motivo] = now()->timestamp;
            }
            $alvos = array_values(array_unique([...$alvos, ...$lista]));
        }
        // Sem aviso entregue não há o que encerrar: a recuperação só sai de queda que alguém soube.
        $depois = $avisados === [] ? [] : ['motivos' => $avisados, 'alvos' => $alvos];
        if ($depois !== $antes) {
            $depois === [] ? Cache::forget(self::INCIDENTE_DATAJUD) : Cache::forever(self::INCIDENTE_DATAJUD, $depois);
        }
    }

    /**
     * Estado atual de cada alvo inscrito, com último sinal bom, incidente aberto e última queda.
     * Só lê: é o que o painel de sessões mostra. Alvo que nunca relatou não aparece.
     *
     * @return array<string, array<string, mixed>>
     */
    public function estados(): array
    {
        $persistidos = $this->persistidos();
        $saida = [];
        foreach (array_keys(self::catalogo()) as $alvo) {
            $relato = $this->relatoAtual($alvo, $persistidos);
            if ($relato === null) {
                continue;
            }
            $saida[$alvo] = $relato + ['em' => null, 'vivo_em' => null, 'falha_desde' => null] + [
                'incidente' => Cache::get("rpa:juntas:incidente:{$alvo}"),
                'ultima_queda' => Cache::get("rpa:juntas:ultima_queda:{$alvo}"),
            ];
        }

        return $saida;
    }

    /** Espelho do status já produzido pelo keep-alive: reconstrói a expectativa depois de cache:clear. */
    private function persistidos(): array
    {
        return array_replace($this->lerEspelho('rpa/govbr-manter/status.json'), $this->lerEspelho('rpa/canarios-publicos/status.json'));
    }

    /** Relato vigente de um alvo: cache, batimento de processo, certificado ou espelho mais novo. */
    private function relatoAtual(string $junta, array $persistidos): ?array
    {
        $relato = Cache::get("rpa:juntas:estado:{$junta}");
        if (isset(self::PROCESSOS[$junta])) {
            $relato = $this->lerBatimento(self::PROCESSOS[$junta], $relato);
        }
        if ($junta === 'certificado_a1') {
            $relato = $this->lerCertificado($relato);
        }
        $persistido = $persistidos[$junta] ?? null;
        if (is_array($persistido) && (! is_array($relato)
            || (strtotime($persistido['ultimaLeitura'] ?? '') ?: 0) > (strtotime($relato['em'] ?? '') ?: 0))) {
            $estado = in_array($persistido['estado'] ?? null, self::ESTADOS, true) ? $persistido['estado'] : 'INDEFINIDO';
            $relato = [
                'estado' => $estado,
                'em' => $persistido['ultimaLeitura'] ?? null,
                'falha_desde' => $persistido['falhaDesde'] ?? $persistido['ultimaLeitura'] ?? null,
                'vivo_em' => $estado === 'VIVO' ? ($persistido['ultimaLeitura'] ?? null)
                    : (is_array($relato) ? ($relato['vivo_em'] ?? null) : null),
            ];
        }

        if (! is_array($relato)) {
            return null;
        }
        // Relato VIVO gravado antes de existir `vivo_em`: o próprio relato é o último sinal bom.
        if (($relato['estado'] ?? null) === 'VIVO' && empty($relato['vivo_em'])) {
            $relato['vivo_em'] = $relato['em'] ?? null;
        }

        return $relato;
    }

    /**
     * Fonte comercial → sinais do vigia de que ela depende. Uma fonte só: a venda, o painel e o
     * catálogo de sessões leem daqui.
     *
     * @return array<string, list<string>>
     */
    public function mapaVenda(): array
    {
        $liberadas = (array) config('advocacia.fontes_publicas_liberadas', []);
        $mapa = [];
        if (in_array('mte_certidao_debitos_direta', $liberadas, true)) {
            $mapa['mte_certidao_debitos'] = ['mte', 'mte_atendente'];
        }
        if (in_array('cib_imovel', $liberadas, true)) {
            $mapa['cib_imovel'] = ['cib_atendente'];
        }
        // CCC não tem revenda nem caminho condicionado pela lista de fontes públicas. Só o atendente (06/12/2026): o
        // sinal `ccc` do keep-alive não existe mais e, mudo, deixava a fonte fora com o atendente funcionando.
        $mapa['ccc_ie'] = ['ccc_atendente'];
        foreach (['sigef_parcelas' => 'sigef', 'sigef_detalhes_parcela' => 'sigef.detalhes'] as $fonte => $cfg) {
            if (config($cfg.'.provider') === ($fonte === 'sigef_parcelas' ? 'rpa_sigef_parcelas' : 'rpa_sigef_detalhes')
                && config($cfg.'.habilitado', false)) {
                $mapa[$fonte] = ['sigef_atendente'];
            }
        }
        foreach ([1 => 'primeiro', 2 => 'segundo'] as $grau => $nome) {
            $fonte = 'tjto_eproc_'.$nome.'_grau';
            if (in_array($fonte, $liberadas, true)) {
                $mapa[$fonte] = ['tjto_atendente', 'tjto_'.$grau.'g'];
            }
        }
        foreach ((array) config('consultas.providers.eproc.portais', []) as $tribunal => $portais) {
            foreach ($portais as $caderno => $portal) {
                $fonte = $tribunal.'_eproc_'.str_replace('-', '_', $caderno);
                if (($portal['navegador_honesto'] ?? false) && ($portal['habilitado'] ?? true)
                    && in_array($fonte, $liberadas, true)) {
                    $mapa[$fonte] = ['eproc_transporte'];
                }
            }
        }

        return $mapa;
    }

    /** Chaves comerciais e dependências reais, sem usar pronta() como prova de saúde. */
    private function sincronizarVenda(array $sinais): void
    {
        $saude = app(FonteSaudeService::class);
        foreach ($this->mapaVenda() as $fonte => $dependencias) {
            $falhas = [];
            $completo = true;
            foreach ($dependencias as $alvo) {
                if (! array_key_exists($alvo, $sinais) || $sinais[$alvo] === 'aguardando_sinal_positivo') {
                    $completo = false;
                } elseif ($sinais[$alvo] !== null) {
                    $falhas[] = $alvo.' ('.$sinais[$alvo].')';
                }
            }
            if ($falhas !== []) {
                $saude->marcarSessaoCaida($fonte, implode(', ', $falhas));
            } elseif ($completo) {
                $saude->reabrirSeDerrubadaPelaSessao($fonte);
            }
        }
    }

    private function lerEspelho(string $arquivo): array
    {
        try {
            $disco = Storage::disk('local');
            if ($disco->exists($arquivo)) {
                $dados = json_decode($disco->get($arquivo), true, flags: JSON_THROW_ON_ERROR);

                return is_array($dados) ? $dados : [];
            }
        } catch (\Throwable) {
            Log::warning('Vigia: espelho de status ilegível; usando cache.', ['arquivo' => $arquivo]);
        }

        return [];
    }

    /** Só lê metadados de processo; VIVO aqui não afirma sessão ou consulta funcional. */
    private function lerBatimento(array $spec, mixed $anterior): ?array
    {
        $caminho = ($spec['raiz_app'] ?? false)
            ? rtrim((string) config('rpa.vigilancia.raiz_app', storage_path('app')), '/').'/'.$spec['arquivo']
            : Storage::disk('local')->path($spec['arquivo']);
        if (! is_file($caminho) && ! is_array($anterior)) {
            return null; // processo nunca observado
        }
        try {
            $dados = is_readable($caminho) ? json_decode((string) file_get_contents($caminho), true) : null;
        } catch (\Throwable) {
            $dados = null; // remoção/rotação concorrente: sinal ilegível, não queda do vigia
        }
        $valor = $dados['ts'] ?? null;
        $ts = is_numeric($valor) ? (int) floor((float) $valor / 1000) : (is_string($valor) ? (strtotime($valor) ?: 0) : 0);
        $vivo = $ts > 0 && $ts <= now()->timestamp + 5 && now()->timestamp - $ts <= $spec['segundos'];
        $estado = ! $vivo ? 'PROCESSO_PARADO'
            : (isset($spec['sinal']) && data_get($dados, $spec['sinal']) !== true ? 'INDEFINIDO' : 'VIVO');
        // Sinal de SESSÃO (não de processo): vale o que o atendente conferiu na origem.
        if ($vivo && ($spec['sessao'] ?? false)) {
            $estado = match ($dados['sessao'] ?? null) {
                'VIVA' => 'VIVO',
                'EXPIRADA' => 'CAIU',
                // Atendente vivo que não alcança o Chrome: morto ou "Permitir" pendente.
                'SEM_CONEXAO' => 'SEM_CHROME',
                default => 'INDEFINIDO',
            };
        }

        $vivoAntes = is_array($anterior) ? ($anterior['vivo_em'] ?? null) : null;

        return [
            'estado' => $estado,
            'em' => $ts > 0 ? date(DATE_ATOM, $ts) : ($anterior['em'] ?? now()->toIso8601String()),
            'sessao' => $dados['sessao'] ?? null,
            'falha_desde' => $estado === 'VIVO' ? null : ($anterior['falha_desde'] ?? now()->toIso8601String()),
            // Processo que parou: o último batimento é o último sinal bom que existe. Sinal de SESSÃO
            // não: o processo pode ter batido com a sessão já expirada.
            'vivo_em' => match (true) {
                $estado === 'VIVO' => date(DATE_ATOM, $ts),
                $estado === 'PROCESSO_PARADO' && ! ($spec['sessao'] ?? false) && $ts > 0 => date(DATE_ATOM, $ts),
                default => $vivoAntes,
            },
        ];
    }

    private function lerCertificado(mixed $anterior): ?array
    {
        $arquivo = trim((string) config('consultas.certificado_a1.caminho', ''));
        $senha = (string) config('consultas.certificado_a1.senha', '');
        if ($arquivo === '' && ! is_array($anterior)) {
            return null;
        }
        $estado = 'CERTIFICADO_INVALIDO';
        try {
            $disco = Storage::disk('local');
            if ($arquivo !== '' && $senha !== '' && $disco->exists($arquivo)) {
                $fim = app(CertificadoDigitalService::class)->validadeDoPfx($disco->get($arquivo), $senha);
                if ($fim !== null) {
                    $estado = match (true) {
                        $fim->lessThanOrEqualTo(now()) => 'CERTIFICADO_VENCIDO',
                        $fim->lessThanOrEqualTo(now()->addDays(14)) => 'CERTIFICADO_A_VENCER',
                        default => 'VIVO',
                    };
                }
            }
        } catch (\Throwable) {
            // Mensagem de OpenSSL/config pode conter caminhos/segredos: não a propagar.
        }

        return ['estado' => $estado, 'em' => now()->toIso8601String(),
            'vivo_em' => $estado === 'VIVO' ? now()->toIso8601String() : (is_array($anterior) ? ($anterior['vivo_em'] ?? null) : null)];
    }

    /** @param list<string> $juntas */
    private function avisar(array $juntas, string $motivo): bool
    {
        try {
            $admins = User::where('is_admin', true)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new JuntaSessaoCaiuAdmin($juntas, $motivo));

                return true;
            }
        } catch (\Throwable $e) {
            // Aviso que falha não pode derrubar o relato: o estado já foi gravado.
            Log::warning('Aviso de sessão de junta não saiu', ['juntas' => $juntas, 'motivo' => $motivo, 'erro' => $e->getMessage()]);
        }

        return false;
    }
}
