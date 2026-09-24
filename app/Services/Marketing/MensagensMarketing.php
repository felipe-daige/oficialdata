<?php

namespace App\Services\Marketing;

/**
 * Os modelos de mensagem prontos para uma pessoa específica.
 *
 * Esta CLASSE não envia nada: só preenche os modelos de `config/marketing.php` com o que a pessoa
 * respondeu no cadastro. Quem envia é o painel — o e-mail que abre para quem clicou, ou o painel de
 * WhatsApp INTERNO (`/app/whatsapp?lead=`), nunca `wa.me`.
 *
 * 🔴 Frase sem buraco: quando o cadastro não trouxe empresa ou objetivo, o modelo que depende
 * daquele campo é DESCARTADO em vez de renderizado com um espaço no meio — "consigo te mostrar
 * esse caminho" sem o objetivo é uma mensagem que ninguém manda.
 */
class MensagensMarketing
{
    public function __construct(private readonly MarketingClientesService $clientes) {}

    /**
     * @return array<int, array{slug:string,titulo:string,quando:string,texto:string,assunto:string,mailto:string}>
     */
    public function paraCliente(object $cliente): array
    {
        $valores = $this->valores($cliente);
        $modelos = [];

        foreach ((array) config('marketing.modelos', []) as $modelo) {
            $personas = (array) ($modelo['personas'] ?? []);
            if ($personas !== [] && ! in_array((string) $cliente->persona, $personas, true)) {
                continue;
            }

            $texto = $this->preencher((string) ($modelo['texto'] ?? ''), $valores);
            $assunto = $this->preencher((string) ($modelo['assunto'] ?? 'OficialData'), $valores);

            if ($texto === null || $assunto === null) {
                continue;
            }

            $modelos[] = [
                'slug' => (string) $modelo['slug'],
                'titulo' => (string) $modelo['titulo'],
                'quando' => (string) ($modelo['quando'] ?? ''),
                'texto' => $texto,
                'assunto' => $assunto,
                // 🔴 Nunca `wa.me` aqui: o painel abre o WhatsApp INTERNO (`/app/whatsapp?lead=`),
                // que grava bolha, ack e histórico. Campo removido na Task 6 (2026-09-22) — o
                // último chamador que lia `whatsapp` era a tabela antiga de /app/marketing.
                'mailto' => 'mailto:'.$cliente->email
                    .'?subject='.rawurlencode($assunto)
                    .'&body='.rawurlencode($texto."\n\n"),
            ];
        }

        return $modelos;
    }

    /** O primeiro modelo que serve para esta pessoa — o que os botões da lista usam. */
    public function padrao(object $cliente): ?array
    {
        return $this->paraCliente($cliente)[0] ?? null;
    }

    /**
     * Primeiro nome de QUEM ESTÁ ABORDANDO, para a mensagem sair assinada.
     *
     * 🔴 Lê o ATOR, nunca `auth()->user()`: `/app/marketing/*` não está na lista de rotas pessoais
     * do `ResolveAccountContext`, que ali troca o usuário da request pelo DONO da conta — um
     * colaborador assinaria a mensagem com o nome do dono.
     *
     * Cai em "a equipe" quando o cadastro não tem nome, mesma reserva das respostas rápidas do
     * inbox: o placeholder cru jamais chega ao cliente. E por SEMPRE devolver algo, nunca derruba
     * o modelo pela regra da frase sem buraco — o que seria grave aqui, porque a boas-vindas é o
     * primeiro modelo, o que o rascunho do WhatsApp abre por padrão.
     */
    private function agente(): string
    {
        $ator = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor()
            : \Illuminate\Support\Facades\Auth::user();

        // Capitalizado pela mesma razão do nome do cliente: quem opera também digitou o próprio
        // nome no cadastro, e a assinatura da mensagem é a cara da empresa.
        $primeiro = \App\Support\TextoOficial::nomePessoa(
            \Illuminate\Support\Str::before(trim((string) ($ator?->name ?? '')), ' ')
        );

        return $primeiro ?? 'a equipe';
    }

    /** @return array<string,?string> */
    private function valores(object $cliente): array
    {
        $objetivo = $this->clientes->rotuloObjetivo($cliente->persona, $cliente->objetivo_inicial);
        $perfil = $cliente->persona ? $this->clientes->rotuloPersona($cliente->persona) : null;

        return [
            // "tudo bem" é o fallback do vocativo: "Olá, tudo bem!" continua sendo uma saudação,
            // e "Olá, !" denuncia o cadastro incompleto para o próprio cliente.
            // Capitalizado na LEITURA: quem se cadastra digita o próprio nome em caixa baixa, e
            // "Olá, isaac!" é o primeiro contato da empresa com a pessoa. `TextoOficial::nomeProprio`
            // não serve aqui — ele só age em texto GRITADO, por design.
            '{primeiro_nome}' => \App\Support\TextoOficial::nomePessoa($cliente->name) ?: 'tudo bem',
            // Quem assina a mensagem. Sempre preenchido (ver `agente()`) — o único placeholder,
            // junto de `{primeiro_nome}`, que nunca derruba o modelo.
            '{agente}' => $this->agente(),
            '{nome}' => \App\Support\TextoOficial::nomePessoa($cliente->name.' '.$cliente->sobrenome),
            '{empresa}' => trim((string) $cliente->empresa) ?: null,
            // O catálogo do cadastro entrega o rótulo capitalizado ("Avaliar um fornecedor") e
            // aqui ele entra no meio da frase.
            '{objetivo}' => $objetivo ? mb_strtolower(mb_substr($objetivo, 0, 1)).mb_substr($objetivo, 1) : null,
            '{perfil}' => $perfil !== '—' ? $perfil : null,
        ];
    }

    /** Devolve `null` quando o modelo pede um campo que esta pessoa não tem. */
    private function preencher(string $texto, array $valores): ?string
    {
        foreach ($valores as $chave => $valor) {
            if (! str_contains($texto, $chave)) {
                continue;
            }

            if ($valor === null || $valor === '') {
                return null;
            }

            $texto = str_replace($chave, $valor, $texto);
        }

        return $texto;
    }
}
