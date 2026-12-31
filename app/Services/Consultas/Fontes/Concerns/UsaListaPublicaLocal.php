<?php

namespace App\Services\Consultas\Fontes\Concerns;

use App\Services\Consultas\Providers\ListasPublicasProvider;
use App\Services\ListasPublicas\BuscaListasPublicas;
use Illuminate\Support\Facades\Cache;

/**
 * Fonte de lista pública na base própria. Em OFAC, ONU, ICIJ e lista suja do MTE o provider troca
 * por `.env`: `consultas.<chave>_provider` = `infosimples` (revenda, padrão) ou `listas_publicas`
 * (base local no banco `rfb`, R$ 0). PEP, União Europeia e Reino Unido não têm revenda: são fixas em
 * `listas_publicas`.
 *
 * Chave, preço, veredito e mapeamento não mudam: o {@see ListasPublicasProvider} devolve o envelope
 * da revenda. No ramo local o gate deixa de depender do token da InfoSimples (fornecedor que a fonte
 * não usa) e passa a exigir a lista carregada, com cache curto como na PGFN.
 */
trait UsaListaPublicaLocal
{
    public function provider(): string
    {
        return (string) config('consultas.'.$this->chave().'_provider', 'infosimples');
    }

    public function pronta(): bool
    {
        if ($this->provider() === ListasPublicasProvider::NOME) {
            $lista = ListasPublicasProvider::LISTA_POR_SLUG[$this->slug()];

            return $this->validadaParaPublico()
                && Cache::remember("listas-publicas:disponivel:{$lista}", 300, fn () => app(BuscaListasPublicas::class)->disponivel($lista));
        }

        return parent::pronta() && $this->validadaParaPublico();
    }
}
