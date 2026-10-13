<?php

namespace App\Support;

use App\Models\OabMonitorada;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Agrupa as OABs da conta por TITULAR — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §Revisão da tela.
 *
 * Escritório cadastra a OAB de cada advogado; advogado cadastra as inscrições suplementares. As
 * suplementares são a MESMA pessoa e não merecem filtro próprio, então a chave é o `titular_nome`
 * que o DJEN devolve, sem acento e sem caixa. OAB sem titular (o DJEN não tem publicação dela) fica
 * sozinha, rotulada pela inscrição — agrupar os nulos juntaria advogados diferentes.
 */
class TitularesOab
{
    /**
     * @param  Collection<int, OabMonitorada>  $oabs
     * @return list<array{chave: string, rotulo: string, oabs: Collection<int, OabMonitorada>}>
     */
    public static function agrupar(Collection $oabs): array
    {
        $grupos = [];
        foreach ($oabs as $oab) {
            $nome = trim((string) $oab->titular_nome);
            $chave = $nome !== '' ? Str::slug($nome) : 'oab-'.$oab->id;
            $grupos[$chave] ??= ['chave' => $chave, 'rotulo' => $nome !== '' ? $nome : 'OAB '.self::rotuloOab($oab), 'oabs' => collect()];
            $grupos[$chave]['oabs']->push($oab);
        }

        return array_values($grupos);
    }

    public static function rotuloOab(OabMonitorada $oab): string
    {
        return $oab->uf.' '.number_format((int) $oab->numero, 0, '', '.').($oab->complemento ?? '');
    }
}
