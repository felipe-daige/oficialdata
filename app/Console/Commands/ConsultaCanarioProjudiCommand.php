<?php

namespace App\Console\Commands;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Canário do TJPR/Projudi — RELIGA a fonte sozinha quando o pool BR volta, e a mantém fora enquanto
 * o reCAPTCHA Enterprise por score está queimado.
 *
 * ## Por que existe (e por que não é o canário do e-SAJ)
 *
 * A pesquisa do Projudi passa por reCAPTCHA Enterprise POR SCORE: do IP certo (BR residencial) ela
 * entrega ~2/3 por tentativa, e o pool "queima" sob volume (medido 2026-09-21). Produção sobrevive
 * a isso com os 3 retries do job (~96%), mas quando o pool cai a ~0 a fonte precisa SAIR da venda —
 * e VOLTAR sozinha quando recuperar, sem ninguém editar `.env`.
 *
 * O `consulta:canario-tribunal` só sabe falar e-SAJ; este roda o provider do Projudi
 * (`ProviderResolver->resolver('projudi')`, o mesmo caminho observado dos jobs) e usa o MESMO
 * `FonteSaudeService`: `reabrirSeDerrubadaPeloCanario` quando saudável, `marcarFormaQuebrada` quando
 * não. Só o canário reabre o que o canário derrubou — decisão manual (`fontes_em_manutencao`) vence.
 *
 * ## Contra o "pisca" do 2/3
 *
 * Uma tentativa falha 1/3 das vezes mesmo saudável. Por isso a corrida faz `tentativas` (2) e só
 * considera QUEIMADO quando TODAS falham — espelhando o auto-retry de produção. Pool saudável passa
 * em ≥1; pool queimado dá 0. O egresso é o mesmo dos dois graus, então mede-se o 1º e decide-se os
 * dois. Custo: no máximo `tentativas` tokens por corrida (tagueados `origem='canario'`).
 */
class ConsultaCanarioProjudiCommand extends Command
{
    protected $signature = 'consulta:canario-projudi {--tentativas=} {--forcar : Sonda mesmo com a fonte já disponível}';

    protected $description = 'Busca real no Projudi (TJPR): religa a fonte quando o pool BR volta, tira quando queima.';

    private const FONTES = ['tjpr_projudi_primeiro_grau', 'tjpr_projudi_segundo_grau'];

    public function handle(
        FonteRegistry $registry,
        ProviderResolver $resolver,
        FonteSaudeService $saude,
        RegistroCustoProvedor $custo,
    ): int {
        if (! config('consultas.canario_projudi.ativo', true)) {
            $this->comment('Canário do Projudi desligado em config("consultas.canario_projudi.ativo").');

            return self::SUCCESS;
        }

        // Fonte que o gate de config NÃO habilitou não é gerida aqui: sem `pronta()` de base (env +
        // liberada + residencial) não há o que religar. `pronta()` já ignora o breaker? Não — por
        // isso checamos o par (config habilita) via a 1ª fonte, cujo pronta() lê a config, não o
        // breaker. Se a config estiver off, o canário é no-op.
        $primeiro = collect($registry->todas())->first(fn ($f) => $f->chave() === self::FONTES[0]);
        if ($primeiro === null) {
            $this->error('Fonte tjpr_projudi_primeiro_grau não registrada.');

            return self::SUCCESS;
        }

        // Decisão manual de manutenção vence o canário.
        foreach (self::FONTES as $c) {
            if (CatalogoFontesAvulsas::emManutencao($c)) {
                $this->comment("{$c} em manutenção — canário não mexe.");

                return self::SUCCESS;
            }
        }

        // 🔴 SÓ SONDA QUANDO ESTÁ DOWN — economia de IP. Fonte no ar já é vigiada de graça pelo
        // tráfego real (o breaker do `FonteSaudeService` a derruba se as consultas reais falharem);
        // sondar de novo aqui só QUEIMARIA o pool do reCAPTCHA à toa. O canário existe para o que o
        // tráfego real não consegue: RE-ABRIR uma fonte que está fora (ninguém a consulta parada).
        // `--forcar` sonda mesmo assim (teste manual).
        $algumFora = collect(self::FONTES)->contains(fn ($c) => $registry->indisponivel($c));
        if (! $algumFora && ! $this->option('forcar')) {
            $this->comment('Projudi já disponível — tráfego real + breaker cuidam; canário não gasta solve.');

            return self::SUCCESS;
        }

        $tentativas = max(1, (int) ($this->option('tentativas') ?: config('consultas.canario_projudi.tentativas', 2)));
        $documento = (string) config('consultas.canario_projudi.alvo');
        $alvoNome = (string) config('consultas.canario_projudi.alvo_nome');

        if ($documento === '') {
            $this->error('Sem alvo em config("consultas.canario_projudi.alvo").');

            return self::SUCCESS;
        }

        $provider = $resolver->resolver('projudi');
        $custo->contexto('canario');

        $saudavel = false;
        $ultimo = 'sem tentativa';
        try {
            for ($t = 1; $t <= $tentativas; $t++) {
                $r = $provider->consultar('projudi/tjpr/primeiro-grau', [
                    'documento' => $documento,
                    'alvo_nome' => $alvoNome,
                ]);
                $procs = count($r->raw['data'][0]['processos'] ?? []);
                $ultimo = $r->status.($procs > 0 ? " procs={$procs}" : '').($r->mensagem ? ' '.$r->mensagem : '');
                if ($r->status === 'sucesso' && $procs > 0) {
                    $saudavel = true;
                    break;
                }
            }
        } finally {
            $custo->esquecerContexto();
        }

        if ($saudavel) {
            foreach (self::FONTES as $c) {
                $saude->reabrirSeDerrubadaPeloCanario($c);
            }
            $this->info("Projudi SAUDÁVEL ({$ultimo}) — fonte reaberta se estava derrubada pelo canário.");

            return self::SUCCESS;
        }

        foreach (self::FONTES as $c) {
            $saude->marcarFormaQuebrada($c, 'Projudi: reCAPTCHA por score não passou em '.$tentativas.' tentativas ('.$ultimo.')');
        }
        Log::warning('Canário do Projudi: pool queimado, fonte fora da venda', ['ultimo' => $ultimo, 'tentativas' => $tentativas]);
        $this->warn("Projudi QUEIMADO ({$ultimo}) — fonte fora da venda; tenta de novo na próxima corrida.");

        return self::SUCCESS;
    }
}
