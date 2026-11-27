<?php

namespace App\Services\Assistente;

use App\Models\AssistenteConversa;
use App\Models\AssistenteMensagem;
use App\Models\User;
use Illuminate\Support\Str;

/** Conversa do assistente no banco, privada do ator. O modelo recebe só os pares usuário/assistente. */
class HistoricoConversa
{
    private const MAX_BYTES = 35000;

    private const MAX_MENSAGENS = 28;

    /** Título automático: cabe na barra do celular sem truncar no CSS e sobra folga na coluna de 160. */
    private const MAX_TITULO = 60;

    /** Quantas mensagens do assistente a leitura de cartões varre para trás (payload é jsonb). */
    private const MAX_CARTOES_LIDOS = 12;

    /**
     * Sem id: retoma a conversa de ATIVIDADE mais recente (`updated_at`), não a mais nova por id — conversa
     * antiga reaberta fica aberta também, e a ordem de criação devolveria a pessoa para a outra. Com id:
     * conversa encerrada ABRE (é o histórico); de outro ator ou arquivada, 403 — nunca 404, que revelaria o id.
     */
    public function abrir(User $ator, ?int $conversaId = null, ?User $dono = null): AssistenteConversa
    {
        if ($conversaId !== null) {
            $conversa = AssistenteConversa::doAtor($ator->id)->naoArquivada()->find($conversaId);
            abort_if($conversa === null, 403, 'Conversa indisponível.');

            return $conversa;
        }

        return $this->correnteDe($ator) ?? $this->nova($ator, $dono);
    }

    /**
     * Conversa NOVA, sem encerrar as outras: elas seguem abertas na gaveta, com as confirmações que
     * tiverem. É o caminho do pedido da home (26/11/2026), que caía na última conversa.
     */
    public function nova(User $ator, ?User $dono = null): AssistenteConversa
    {
        return AssistenteConversa::create(['user_id' => ($dono ?? $ator)->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);
    }

    /** A conversa que `abrir()` retomaria, SEM criar nenhuma — é o que a lista marca como corrente. */
    public function correnteDe(User $ator): ?AssistenteConversa
    {
        return AssistenteConversa::doAtor($ator->id)->naoArquivada()->whereNull('encerrada_em')
            ->orderByDesc('updated_at')->orderByDesc('id')->first();
    }

    /**
     * Como `abrir()`, mas recusa conversa ENCERRADA. É o caminho da confirmação de prévia: salvar um cálculo
     * é escrita, e só a conversa ativa escreve. `abrir()` afrouxou essa trava de propósito, para a gaveta
     * poder mostrar o histórico; aqui a trava continua, senão prévia de conversa encerrada voltaria a gravar.
     */
    public function abrirAtiva(User $ator, ?int $conversaId = null, ?User $dono = null): AssistenteConversa
    {
        $conversa = $this->abrir($ator, $conversaId, $dono);
        abort_if($conversa->encerrada_em !== null, 403, 'Conversa indisponível.');

        return $conversa;
    }

    /**
     * Dá nome à conversa a partir do primeiro pedido, uma vez só. Chamado no controller ANTES de enfileirar:
     * `registrarUsuario` só roda no fim do turno (até 240 s depois), e a lista precisa do nome já — turno que
     * falha também, senão a conversa fica anônima para sempre. Sem chamada ao modelo: é o texto da pessoa.
     */
    public function nomearSeNecessario(AssistenteConversa $c, string $texto): void
    {
        if ($c->titulo === null || $c->titulo === '') {
            $c->update(['titulo' => $this->tituloDe($texto)]);
        }
    }

    /** Espaços colapsados e corte em 60 caracteres, recuando até o fim da palavra. `mb_*` para não partir UTF-8. */
    public function tituloDe(string $texto): string
    {
        $limpo = trim((string) preg_replace('/\s+/u', ' ', $texto));
        if (mb_strlen($limpo) <= self::MAX_TITULO) {
            return $limpo;
        }
        $corte = mb_substr($limpo, 0, self::MAX_TITULO);
        if (mb_substr($limpo, self::MAX_TITULO, 1) !== ' ') {
            $espaco = mb_strrpos($corte, ' ');
            if ($espaco !== false && $espaco >= 20) {
                $corte = mb_substr($corte, 0, $espaco);
            }
        }

        return rtrim($corte)."\u{2026}";
    }

    public function registrarUsuario(AssistenteConversa $c, string $texto): AssistenteMensagem
    {
        $mensagem = $c->mensagens()->create(['papel' => 'usuario', 'texto' => $texto]);
        // Mensagem filha não toca o pai sozinha, e `updated_at` é o que ordena a gaveta por atividade.
        $c->touch();

        return $mensagem;
    }

    public function registrarAssistente(AssistenteConversa $c, string $texto, array $resultados, bool $incompleta = false): AssistenteMensagem
    {
        // O token de confirmação vale 10 minutos e só a UI do turno vivo o usa (via canal/`fim`). Persistido, seria
        // re-emitido no HTML a cada recarga muito depois de expirar: a conversa reaberta não confirma nada.
        $resultados = array_map(function ($r) {
            if (is_array($r) && is_array($r['resultado'] ?? null)) {
                unset($r['resultado']['confirmacao']);
            }

            return $r;
        }, $resultados);

        $mensagem = $c->mensagens()->create(['papel' => 'assistente', 'texto' => $texto,
            'payload' => $resultados === [] ? null : $resultados, 'incompleta' => $incompleta]);
        $c->touch();

        return $mensagem;
    }

    /** Formato `input` do Responses API: pares completos, do mais recente para trás, dentro do teto. */
    public function paraModelo(AssistenteConversa $c): array
    {
        $pares = [];
        $pendente = null;
        foreach ($c->mensagens()->whereIn('papel', ['usuario', 'assistente'])->orderBy('id')->get(['papel', 'texto']) as $m) {
            if ($m->papel === 'usuario') {
                $pendente = $m->texto; // usuário sem resposta (turno que falhou) é descartado
            } elseif ($pendente !== null) {
                $pares[] = [['role' => 'user', 'content' => $pendente], ['role' => 'assistant', 'content' => (string) $m->texto]];
                $pendente = null;
            } elseif ($pares !== [] && trim((string) $m->texto) !== '') {
                // Fala da Clara sem pedido antes: o desfecho de um clique (busca do CPF, 26/11/2026). Entra junto da
                // resposta anterior; descartada, o modelo não saberia o CPF que a pessoa acabou de pagar para achar.
                $ultimo = count($pares) - 1;
                $pares[$ultimo][1]['content'] .= "\n\n".$m->texto;
            }
        }
        $saida = [];
        $bytes = 0;
        foreach (array_reverse($pares) as $par) {
            $bytes += strlen(json_encode($par));
            if ($bytes > self::MAX_BYTES || count($saida) + 2 > self::MAX_MENSAGENS) {
                break;
            }
            array_unshift($saida, ...$par);
        }

        return $saida;
    }

    /**
     * Cartões de catálogo que JÁ estão na tela desta conversa, no formato `PF:grupo:UF`
     * (`PF::` = panorama, UF vazia = sem recorte de estado).
     *
     * 🔴 `paraModelo()` manda ao modelo SÓ os pares de texto: resultado de ferramenta não volta em
     * turno nenhum. Sem esta leitura, o modelo não tem como saber o que a pessoa está vendo e
     * repete o panorama a cada mensagem — foi o que aconteceu em 09/11/2026, quando dizer "é de São
     * Paulo" devolveu o catálogo inteiro outra vez e depois as mesmas 89 certidões. É memória de
     * TELA, não de dado: nenhuma fonte, preço ou nome de alvo entra aqui.
     *
     * @return list<string>
     */
    /** Identidade do cartão de roteiro; a mesma string serve à guarda e à leitura do histórico. */
    public static function cartaoRoteiro(string $pauta, string $tipoPessoa, string $uf): string
    {
        return 'roteiro:'.strtolower(trim($pauta)).':'.strtoupper(trim($tipoPessoa)).':'.strtoupper(trim($uf));
    }

    public function cartoesCatalogo(AssistenteConversa $c): array
    {
        $vistos = [];
        $mensagens = $c->mensagens()->where('papel', 'assistente')->whereNotNull('payload')
            ->orderByDesc('id')->limit(self::MAX_CARTOES_LIDOS)->get(['payload']);
        foreach ($mensagens as $m) {
            foreach ((array) $m->payload as $r) {
                $ferramenta = (string) ($r['ferramenta'] ?? '');
                if (! in_array($ferramenta, ['catalogo_fontes', 'roteiro_consulta'], true)) {
                    continue;
                }
                $res = (array) ($r['resultado'] ?? []);
                if (isset($res['erro'])) {
                    continue;
                }
                if ($ferramenta === 'roteiro_consulta') {
                    $cartao = self::cartaoRoteiro((string) ($res['pauta'] ?? ''), (string) ($res['tipo_pessoa'] ?? ''), (string) ($res['uf'] ?? ''));
                    if (! in_array($cartao, $vistos, true)) {
                        $vistos[] = $cartao;
                    }

                    continue;
                }
                $cartao = strtoupper((string) ($res['tipo_pessoa'] ?? '')).':'
                    .(string) ($res['grupo'] ?? '').':'.strtoupper((string) ($res['uf'] ?? ''));
                if (! in_array($cartao, $vistos, true)) {
                    $vistos[] = $cartao;
                }
            }
        }

        return array_reverse($vistos);
    }

    /**
     * O alvo de quem a conversa está falando: o da consulta preparada mais recente ou, sem nenhuma, o
     * único cadastro que a última busca achou. Mais as fontes já pedidas para ele no chat.
     *
     * 🔴 Mesma razão de `cartoesCatalogo()`: o modelo não vê resultado de ferramenta de turno anterior.
     * Na conversa 37 (20/11/2026), "quais outras consultas você recomendaria" logo depois da CNDT do
     * Felipe rodou `buscar_alvo` de novo e pintou a lista de alvos com o mesmo Felipe, e a recomendação
     * saiu sem saber o que já tinha sido consultado. Memória de TELA: tipo, id e chaves, nunca o nome.
     *
     * @return array{tipo: string, id: int, tipo_pessoa: ?string, fontes: list<string>}|null
     */
    public function alvoEmFoco(AssistenteConversa $c): ?array
    {
        $foco = null;
        $fontes = [];
        $mensagens = $c->mensagens()->where('papel', 'assistente')->whereNotNull('payload')
            ->orderByDesc('id')->limit(self::MAX_CARTOES_LIDOS)->get(['payload']);
        foreach ($mensagens as $m) {
            $cestas = $buscas = [];
            foreach ((array) $m->payload as $r) {
                $res = (array) ($r['resultado'] ?? []);
                $alvo = (array) ($res['alvo'] ?? []);
                // Alvo novo (id 0) ainda não tem cadastro: não há o que reaproveitar pelo id.
                if (($r['ferramenta'] ?? '') === 'preparar_consulta' && (int) ($alvo['id'] ?? 0) > 0) {
                    $cestas[] = ['tipo' => (string) $alvo['tipo'], 'id' => (int) $alvo['id'],
                        'tipo_pessoa' => $alvo['tipo_pessoa'] ?? null,
                        'fontes' => array_values(array_filter(array_map(fn ($f) => (string) ($f['chave'] ?? ''), (array) ($res['fontes'] ?? []))))];
                }
                $achados = (array) ($res['alvos'] ?? []);
                if (($r['ferramenta'] ?? '') === 'buscar_alvo' && count($achados) === 1 && (int) ($achados[0]['id'] ?? 0) > 0) {
                    $buscas[] = ['tipo' => (string) $achados[0]['tipo'], 'id' => (int) $achados[0]['id'],
                        'tipo_pessoa' => $achados[0]['tipo_pessoa'] ?? null, 'fontes' => []];
                }
            }
            $foco ??= $cestas !== [] ? end($cestas) : ($buscas !== [] ? end($buscas) : null);
            if ($foco === null) {
                continue;
            }
            // Fontes de TODAS as consultas preparadas para o mesmo alvo, da mais antiga para a mais nova.
            foreach (array_reverse($cestas) as $cesta) {
                if ($cesta['tipo'] === $foco['tipo'] && $cesta['id'] === $foco['id']) {
                    $fontes = [...$cesta['fontes'], ...$fontes];
                }
            }
        }
        if ($foco === null) {
            return null;
        }

        return [...$foco, 'fontes' => array_values(array_unique($fontes))];
    }

    /** A busca do CPF pelo nome já apareceu nesta conversa (cartão pronto ou resultado)? */
    public function temBuscaDeCpf(AssistenteConversa $c): bool
    {
        $mensagens = $c->mensagens()->where('papel', 'assistente')->whereNotNull('payload')
            ->orderByDesc('id')->limit(self::MAX_CARTOES_LIDOS)->get(['payload']);

        return $mensagens->contains(fn ($m) => collect((array) $m->payload)
            ->contains(fn ($r) => ($r['ferramenta'] ?? '') === 'descobrir_cpf'));
    }

    /** O que a PESSOA escreveu nas últimas mensagens desta conversa, para detectar um dado que ela citou. */
    public function textoDaPessoa(AssistenteConversa $c, int $mensagens = 10): string
    {
        return $c->mensagens()->where('papel', 'usuario')->orderByDesc('id')->limit($mensagens)
            ->pluck('texto')->reverse()->implode("\n");
    }

    /**
     * "Nova conversa": encerra TODAS as abertas do ator, não só a corrente. Desde que a gaveta deixou
     * reabrir conversa antiga, duas podem ficar abertas ao mesmo tempo — encerrar só a de atividade mais
     * recente deixava a outra viva, e a mensagem seguinte (sem `conversa_id`) caía nela, mandando ao modelo
     * um histórico que a tela acabou de limpar. Não cria conversa: linha órfã sem título a cada clique.
     */
    public function encerrarAbertas(User $ator): int
    {
        return AssistenteConversa::doAtor($ator->id)->naoArquivada()->whereNull('encerrada_em')
            ->update(['encerrada_em' => now()]);
    }

    public function encerrar(AssistenteConversa $c): void
    {
        $c->update(['encerrada_em' => now()]);
    }
}
