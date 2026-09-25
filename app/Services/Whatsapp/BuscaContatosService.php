<?php

namespace App\Services\Whatsapp;

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Support\TelefoneBr;

/**
 * "Com quem eu falo?" — a busca que alimenta o modal de nova conversa do inbox.
 *
 * Três fontes, porque nenhuma sozinha resolve o pedido que originou isto ("não consigo disparar
 * para um contato que não tenha salvo"):
 *
 * 1. `whatsapp_conversas` — quem já falou com a gente. Destino preferido: preserva o histórico.
 * 2. a agenda do aparelho (`findContacts`) — número salvo que nunca escreveu para cá.
 * 3. a base — lead do marketing, cliente e participante, que podem não estar em nenhuma das duas.
 *
 * 🔴 **A base é gateada por `podeAcessarMarketing()`**, não pelo gate da rota. `EnsureWhatsappAcesso`
 * é mais largo (cobre override por `whatsapp_agentes`), e quem não pode abrir a ficha de um lead
 * muito menos pode varrer a base inteira por busca — mesma fronteira que
 * {@see \App\Http\Controllers\Dashboard\WhatsappController::painelLead()} já aplica. Dentro dessa
 * fronteira a busca cruza TODOS os tenants, como todo o resto do inbox (que é interno da
 * OficialData, não uma feature por conta de cliente).
 *
 * 🔴 **Dedup pelo telefone canônico.** A mesma pessoa costuma estar nas três fontes, e três linhas
 * idênticas fariam o agente escolher entre destinos que não têm diferença nenhuma. Quem chega
 * primeiro define a origem; quem chega depois só PREENCHE o que faltava — é assim que a linha da
 * conversa acaba carregando o `lead_id` e a ficha abre ao lado sem uma segunda busca.
 */
class BuscaContatosService
{
    /** A agenda tem ~1.400 registros e o modal busca a cada tecla; uma letra devolveria tudo. */
    private const MINIMO_TERMO = 2;

    private const TETO = 20;

    public function __construct(private readonly EvolutionWhatsappService $evolution) {}

    /**
     * @return array<int, array{nome: string, telefone: ?string, telefone_formatado: ?string,
     *                          origem: string, origem_label: string, conversa_id: ?int, lead_id: ?int,
     *                          foto_url: ?string}>
     */
    public function buscar(string $termo, bool $podeVerBase): array
    {
        $termo = trim($termo);

        if (mb_strlen($termo) < self::MINIMO_TERMO) {
            return [];
        }

        $digitos = preg_replace('/\D/', '', $termo) ?? '';
        // 8 dígitos = número sem DDD, o menor pedaço que ainda identifica alguém. Abaixo disso o
        // "telefone" é um pedaço de qualquer número e casaria com meia base.
        $sufixo = strlen($digitos) >= 8 ? substr($digitos, -8) : null;

        $achados = [];

        $this->somar($achados, $this->dasConversas($termo, $sufixo));
        $this->somar($achados, $this->daAgenda($termo, $sufixo));

        if ($podeVerBase) {
            $this->somar($achados, $this->dosLeads($termo, $sufixo));
            $this->somar($achados, $this->dosClientes($termo, $sufixo));
            $this->somar($achados, $this->dosParticipantes($termo, $sufixo));
        }

        return array_slice(array_values($achados), 0, self::TETO);
    }

    /**
     * Funde o achado no que já existe em vez de empilhar outra linha.
     *
     * Só preenche buraco: `conversa_id`, `lead_id` e `foto_url` de uma fonte mais fraca completam
     * a linha, mas `origem` e `nome` continuam sendo os de quem chegou primeiro — a ordem das
     * fontes em `buscar()` É a ordem de confiança.
     *
     * @param  array<string, array<string, mixed>>  $achados
     * @param  array<int, array<string, mixed>>  $novos
     */
    private function somar(array &$achados, array $novos): void
    {
        foreach ($novos as $novo) {
            $chave = $novo['telefone'] ?? ('jid:'.($novo['jid'] ?? ''));

            if (! isset($achados[$chave])) {
                unset($novo['jid']);
                $achados[$chave] = $novo;

                continue;
            }

            foreach (['conversa_id', 'lead_id', 'foto_url'] as $campo) {
                $achados[$chave][$campo] ??= $novo[$campo] ?? null;
            }
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function dasConversas(string $termo, ?string $sufixo): array
    {
        $conversas = WhatsappConversa::query()
            ->where(function ($q) use ($termo, $sufixo) {
                $q->where('nome_perfil', 'ilike', "%{$termo}%")
                    ->orWhere('apelido', 'ilike', "%{$termo}%");

                if ($sufixo !== null) {
                    $q->orWhere('telefone_e164', 'like', "%{$sufixo}");
                }
            })
            ->orderByDesc('ultima_mensagem_em')
            ->limit(self::TETO)
            ->get();

        return $conversas->map(fn (WhatsappConversa $c) => $this->linha(
            nome: $c->rotulo(),
            telefone: $c->telefone_e164,
            origem: 'conversa',
            origemLabel: 'Já conversou',
            conversaId: $c->id,
            leadId: $c->lead_user_id,
            fotoUrl: $c->foto_perfil_url,
            jid: $c->remote_jid,
        ))->all();
    }

    /**
     * A agenda sincronizada do aparelho. Registro `@lid` fica de FORA: não traz telefone (57 dos
     * 1.391 medidos em 2026-09-22), e oferecer como destino um contato sem número é um clique que
     * só pode falhar. Quem tem `@lid` e já conversou aparece pela fonte 1, que tem o que foi
     * garimpado por `resolverTelefoneDeLid()`.
     *
     * @return array<int, array<string, mixed>>
     */
    private function daAgenda(string $termo, ?string $sufixo): array
    {
        $linhas = [];

        foreach ($this->evolution->buscarContatos() as $jid => $nome) {
            if (! EvolutionWhatsappService::jidTemTelefone($jid)) {
                continue;
            }

            $telefone = TelefoneBr::canonico(EvolutionWhatsappService::numeroDoJid($jid));

            $casaNome = mb_stripos($nome, $termo) !== false;
            $casaTelefone = $sufixo !== null && str_ends_with($telefone, $sufixo);

            if (! $casaNome && ! $casaTelefone) {
                continue;
            }

            $linhas[] = $this->linha(
                nome: $nome,
                telefone: $telefone,
                origem: 'agenda',
                origemLabel: 'Na agenda',
                jid: $jid,
            );
        }

        return $linhas;
    }

    /**
     * Leads do marketing — os MESMOS três predicados de `MarketingClientesService::somenteClientes()`
     * e de `ResolvedorContato::lead()`. Sem eles a busca ofereceria a conta de quem opera o painel
     * como se fosse alguém a abordar.
     *
     * @return array<int, array<string, mixed>>
     */
    private function dosLeads(string $termo, ?string $sufixo): array
    {
        $leads = User::query()
            ->where('is_admin', false)
            ->where('perfil', User::PERFIL_CLIENTE)
            ->whereNull('anonimizado_em')
            ->where(function ($q) use ($termo, $sufixo) {
                $q->whereRaw("concat_ws(' ', name, sobrenome) ilike ?", ["%{$termo}%"])
                    ->orWhere('empresa', 'ilike', "%{$termo}%");

                if ($sufixo !== null) {
                    $q->orWhereRaw("regexp_replace(telefone, '\\D', '', 'g') LIKE ?", ["%{$sufixo}"]);
                }
            })
            ->limit(self::TETO)
            ->get();

        return $leads
            ->map(fn (User $u) => $this->linha(
                nome: trim($u->name.' '.$u->sobrenome) ?: ($u->empresa ?: 'Lead sem nome'),
                telefone: TelefoneBr::canonico($u->telefone),
                origem: 'lead',
                origemLabel: 'Lead',
                leadId: $u->id,
            ))
            ->filter(fn (array $l) => $l['telefone'] !== null)
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function dosClientes(string $termo, ?string $sufixo): array
    {
        $clientes = Cliente::query()
            ->where(function ($q) use ($termo, $sufixo) {
                $q->where('razao_social', 'ilike', "%{$termo}%")
                    ->orWhere('nome', 'ilike', "%{$termo}%")
                    ->orWhere('nome_fantasia', 'ilike', "%{$termo}%");

                if ($sufixo !== null) {
                    $q->orWhereRaw("regexp_replace(telefone, '\\D', '', 'g') LIKE ?", ["%{$sufixo}"]);
                }
            })
            ->limit(self::TETO)
            ->get();

        return $clientes
            ->map(fn (Cliente $c) => $this->linha(
                nome: $c->nomeExibicao() ?: 'Cliente sem nome',
                telefone: TelefoneBr::canonico($c->telefone),
                origem: 'cliente',
                origemLabel: 'Cliente',
            ))
            ->filter(fn (array $l) => $l['telefone'] !== null)
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function dosParticipantes(string $termo, ?string $sufixo): array
    {
        $participantes = Participante::query()
            ->where(function ($q) use ($termo, $sufixo) {
                $q->where('razao_social', 'ilike', "%{$termo}%")
                    ->orWhere('nome_fantasia', 'ilike', "%{$termo}%");

                if ($sufixo !== null) {
                    $q->orWhereRaw("regexp_replace(telefone, '\\D', '', 'g') LIKE ?", ["%{$sufixo}"]);
                }
            })
            ->limit(self::TETO)
            ->get();

        return $participantes
            ->map(fn (Participante $p) => $this->linha(
                nome: $p->razao_social ?: ($p->nome_fantasia ?: 'Participante sem nome'),
                telefone: TelefoneBr::canonico($p->telefone),
                origem: 'participante',
                origemLabel: 'Participante',
            ))
            ->filter(fn (array $l) => $l['telefone'] !== null)
            ->values()
            ->all();
    }

    /**
     * Uma linha do resultado. `telefone` fica `null` quando não tem forma de telefone brasileiro —
     * quem filtra é cada fonte, porque para a conversa o contato sem número ainda é um destino
     * válido (vai pelo `remote_jid`) e para a base não é.
     *
     * @return array<string, mixed>
     */
    private function linha(
        string $nome,
        ?string $telefone,
        string $origem,
        string $origemLabel,
        ?int $conversaId = null,
        ?int $leadId = null,
        ?string $fotoUrl = null,
        ?string $jid = null,
    ): array {
        $canonico = in_array(strlen((string) $telefone), [10, 11], true) ? $telefone : null;

        return [
            'nome' => $nome,
            'telefone' => $canonico,
            'telefone_formatado' => $canonico === null ? null : TelefoneBr::formatar($canonico),
            'origem' => $origem,
            'origem_label' => $origemLabel,
            'conversa_id' => $conversaId,
            'lead_id' => $leadId,
            'foto_url' => $fotoUrl,
            'jid' => $jid,
        ];
    }
}
