<?php

namespace App\Services\Djen;

use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\EsajProcessosFonteBase;
use App\Services\Consultas\ProviderResolver;

/** Carteira da OAB pela busca do PRÓPRIO tribunal, nos estados marcados — só onde foi medida. */
class CarteiraTribunalOab
{
    private const MAX_PAGINAS = 40; // 25 × 40 = teto de 1.000 do portal

    public function __construct(private FonteRegistry $registry, private ProviderResolver $providers, private ProgressoOab $progresso) {}

    /** @return list<EsajProcessosFonteBase> */
    private function fontesDe(array $ufs): array
    {
        return array_values(array_filter($this->registry->todas(), fn ($f) => $f instanceof EsajProcessosFonteBase
            && $f->aceitaBuscaPorOab() && $f->pronta()
            && in_array(VarreduraOab::UFS_TJ[$f->tribunaisAtendidos()[0] ?? ''] ?? null, $ufs, true)));
    }

    /** @return array<string, 'completa'|'intimacoes'> */
    public function cobertura(array $ufs): array
    {
        $comBusca = array_map(fn ($f) => VarreduraOab::UFS_TJ[$f->tribunaisAtendidos()[0]], $this->fontesDe(array_values(VarreduraOab::UFS_TJ)));

        return collect($ufs)->mapWithKeys(fn ($uf) => [$uf => in_array($uf, $comBusca, true) ? 'completa' : 'intimacoes'])->all();
    }

    /** @return array{fontes: int, processos: int} */
    public function buscar(OabMonitorada $oab): array
    {
        $fontes = $this->fontesDe($oab->estados ?? [$oab->uf]);
        $total = 0;
        $unidades = array_map(fn ($f) => ['sigla' => $f->siglaCurta(), 'nome' => $this->nomeDe($f)], $fontes);
        $this->progresso->carteiraInicio($oab, $unidades);

        foreach ($fontes as $i => $fonte) {
            try {
                $total += $this->daFonte($oab, $fonte);
            } catch (\Throwable $e) {
                // Um portal que cai não pode levar os outros junto: a busca semanal tenta de novo.
                report($e);
            }
            $this->progresso->carteiraFonte($oab, $i + 1, $unidades[$i + 1]['nome'] ?? null);
        }

        $oab->update(['carteira_buscada_em' => now()]);
        $this->progresso->carteiraFim($oab);

        return ['fontes' => count($fontes), 'processos' => $total];
    }

    /** `TJSP-1` → `TJSP 1º grau`: o que a frase do cartão diz que está rodando. */
    private function nomeDe(EsajProcessosFonteBase $fonte): string
    {
        return explode('-', $fonte->siglaCurta())[0].' '.($fonte->grausAtendidos()[0] ?? 1).'º grau';
    }

    private function daFonte(OabMonitorada $oab, EsajProcessosFonteBase $fonte): int
    {
        $total = 0;
        $provider = $this->providers->resolver($fonte->provider());
        for ($pagina = 1; $pagina <= self::MAX_PAGINAS; $pagina++) {
            $params = $fonte->params(['oab' => $oab->uf.$oab->numero, 'pagina' => $pagina]) + ['somente_relacao' => true];
            $r = $provider->consultar($fonte->slug(), $params);
            $dados = $r->raw['data'][0] ?? [];
            foreach ($dados['processos'] ?? [] as $item) {
                $total += $this->entrar($oab, (string) ($item['processo'] ?? ''), $fonte) ? 1 : 0;
            }
            if ($r->status !== 'sucesso' || $pagina >= (int) ($dados['paginas'] ?? 1)) {
                break;
            }
        }

        return $total;
    }

    private function entrar(OabMonitorada $oab, string $formatado, EsajProcessosFonteBase $fonte): bool
    {
        $numero = preg_replace('/\D/', '', $formatado);
        if (strlen($numero) !== 20) {
            return false;
        }

        $p = Processo::withoutGlobalScopes()->firstOrCreate(
            ['user_id' => $oab->user_id, 'numero_cnj' => $numero],
            ['numero_formatado' => $formatado, 'tribunal' => RegistrarComunicacoesDjen::segmentoDe($numero),
                'grau' => $fonte->grausAtendidos()[0] ?? 1, 'fonte_chave' => $fonte->chave(), 'monitorado' => false,
                'primeira_vez_em' => now(), 'ultima_vez_visto_em' => now()],
        );

        $novo = ! \Illuminate\Support\Facades\DB::table('oab_processos')->where('oab_monitorada_id', $oab->id)->where('processo_id', $p->id)->exists();
        $oab->vincular($p->id, 'tribunal');

        return $novo;
    }
}
