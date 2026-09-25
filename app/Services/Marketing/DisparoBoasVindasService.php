<?php

namespace App\Services\Marketing;

use App\Jobs\EnviarBoasVindasLeadJob;
use App\Models\ContatoMarketing;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Rules\TelefoneBr as RegraTelefoneBr;
use App\Support\TelefoneBr;

/**
 * O mutirão de boas-vindas: montar o lote e ESPAÇAR os envios.
 *
 * 🔴 **Esta classe não decide se um envio pode sair** — só quando ele é TENTADO. Janela de
 * horário, teto diário e serialização entre os 3 workers vivem em
 * {@see \App\Jobs\EnviarBoasVindasLeadJob}, porque freio aplicado por quem despacha é freio que
 * três workers furam ao mesmo tempo. Aqui mora o quarto freio, o jitter, que é justamente o que
 * precisa ser decidido de uma vez para o lote inteiro.
 *
 * **`preparar()` é o que a tela mostra antes de confirmar.** Ninguém dispara às cegas: a
 * confirmação lista quem recebe, o texto exato de cada um e quem fica de fora com o motivo. Os
 * mesmos pulos são reconferidos dentro do job — a tela é promessa, o job é autoridade, e entre a
 * confirmação e o envio podem passar 30 minutos em que alguém respondeu.
 *
 * 🔴 **O texto é resolvido AQUI e viaja pronto dentro do job.** `MensagensMarketing::agente()` lê
 * o ATOR do contexto para assinar a mensagem, e no worker não existe ator nenhum: resolver o
 * modelo lá dentro assinaria todo o lote como "a equipe", quebrando calada a regra de que toda
 * mensagem é assinada por gente (`config/marketing.php`). Por isso o job recebe `string $texto`, e
 * não um id de modelo.
 */
class DisparoBoasVindasService
{
    public function __construct(
        private readonly MarketingClientesService $clientes,
        private readonly MensagensMarketing $mensagens,
    ) {}

    /**
     * Quem recebe, o que recebe, e quem fica de fora por quê.
     *
     * @param  array<int, int>  $leadIds
     * @return array{enviaveis: array<int, array{lead_id:int, nome:string, telefone:string, texto:string}>,
     *               pulados: array<int, array{lead_id:int, nome:string, motivo:string}>}
     */
    public function preparar(array $leadIds, User $ator): array
    {
        $enviaveis = [];
        $pulados = [];

        foreach (array_unique($leadIds) as $id) {
            // Projeção FECHADA do marketing, nunca `User::find()`: é ela que aplica os três
            // predicados da fronteira (não admin, perfil cliente, não anonimizado). Id de fora
            // volta `null` e some da lista sem virar linha de "pulado" — não é lead, e dizer
            // "pulei o fulano" confirmaria que aquele id existe.
            $cadastro = $this->clientes->cliente((int) $id);

            if ($cadastro === null) {
                continue;
            }

            $nome = trim(($cadastro->name ?? '').' '.($cadastro->sobrenome ?? '')) ?: 'Sem nome';
            $motivo = $this->motivoParaPular($cadastro);

            if ($motivo !== null) {
                $pulados[] = ['lead_id' => (int) $cadastro->id, 'nome' => $nome, 'motivo' => $motivo];

                continue;
            }

            $modelo = $this->mensagens->padrao($cadastro);

            if ($modelo === null) {
                // Todo modelo que dependia de campo vazio foi descartado e não sobrou nenhum.
                // Mandar texto cru com buraco no meio é pior que não mandar.
                $pulados[] = ['lead_id' => (int) $cadastro->id, 'nome' => $nome, 'motivo' => 'sem mensagem que sirva'];

                continue;
            }

            $enviaveis[] = [
                'lead_id' => (int) $cadastro->id,
                'nome' => $nome,
                'telefone' => TelefoneBr::formatar(TelefoneBr::canonico($cadastro->telefone)),
                'texto' => $modelo['texto'],
            ];
        }

        return ['enviaveis' => $enviaveis, 'pulados' => $pulados];
    }

    /**
     * Agenda o lote. Devolve o plano, com quantos entraram de fato.
     *
     * @param  array<int, int>  $leadIds
     * @return array{enviaveis: array<int, array<string, mixed>>, pulados: array<int, array<string, mixed>>, agendados: int}
     */
    public function disparar(array $leadIds, User $ator): array
    {
        $plano = $this->preparar($leadIds, $ator);

        // Teto do LOTE (diferente do teto do dia, que é do job): freio de futuro. Hoje entram ~1,4
        // cadastros por dia, mas um lote de mil por engano não pode depender de alguém lembrar de
        // não clicar.
        $enviaveis = array_slice($plano['enviaveis'], 0, (int) config('marketing.disparo.teto_lote', 50));

        $min = (int) config('marketing.disparo.intervalo_min', 20);
        $max = (int) config('marketing.disparo.intervalo_max', 60);

        $acumulado = 0;

        foreach ($enviaveis as $i => $item) {
            // 🔴 Sorteado a cada passo, não um passo fixo: cadência exata (sempre 30s) é assinatura
            // de robô tanto quanto mandar tudo junto. O primeiro sai na hora — esperar para
            // começar só faria quem clicou achar que não funcionou.
            if ($i > 0) {
                $acumulado += random_int($min, $max);
            }

            EnviarBoasVindasLeadJob::dispatch($item['lead_id'], $ator->id, $item['texto'])
                ->delay($acumulado);
        }

        return [
            'enviaveis' => $enviaveis,
            'pulados' => $plano['pulados'],
            'agendados' => count($enviaveis),
        ];
    }

    /**
     * O motivo pelo qual esta pessoa fica de fora, ou `null` se ela entra.
     *
     * A ordem importa: "sem telefone" antes de "fora de forma brasileira" porque vazio é um caso
     * de cadastro incompleto, não de número errado — e a frase muda o que quem lê vai fazer.
     */
    private function motivoParaPular(object $cadastro): ?string
    {
        $telefone = TelefoneBr::canonico($cadastro->telefone ?? null);

        if (blank($telefone)) {
            return 'sem telefone';
        }

        $erro = null;
        // A MESMA regra do formulário, rodada à mão porque aqui o valor vem do cadastro e não de
        // um `Request`. Ela deixa passar o vazio de propósito (a obrigatoriedade é do `required`
        // de quem a usa), e é por isso que o `blank()` acima vem antes.
        (new RegraTelefoneBr)->validate('telefone', $telefone, function () use (&$erro) {
            $erro = true;
        });

        if ($erro !== null) {
            return 'telefone fora de forma brasileira';
        }

        if (ContatoMarketing::where('user_id', $cadastro->id)->exists()) {
            return 'já abordado';
        }

        if (WhatsappConversa::where('lead_user_id', $cadastro->id)->exists()) {
            return 'já tem conversa aberta';
        }

        return null;
    }
}
