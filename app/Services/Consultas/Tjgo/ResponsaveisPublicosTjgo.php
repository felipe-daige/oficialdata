<?php

namespace App\Services\Consultas\Tjgo;

use App\Support\Egresso\Egresso;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;

/** Operações oficiais 74/77; complemento opcional de uma ficha pública já confirmada. */
class ResponsaveisPublicosTjgo
{
    public function consultar(string $numero): array
    {
        $vazio = ['magistrados' => [], 'paginas' => []];
        if (! preg_match('/^\d{7}-\d{2}\.\d{4}\.8\.09\.\d{4}$/', $numero)) {
            return $vazio;
        }
        $saida = Egresso::para('tjgo_servicos_publicos');
        if ($saida->recusa() || $saida->url() !== null) {
            return $vazio;
        }
        $url = rtrim((string) config('consultas.providers.projudi_tjgo.url'), '/').'/ServicosPublicos';
        $http = $saida->aplicar(Http::withOptions(['allow_redirects' => false]))
            ->timeout(max(1, min(15, (int) config('consultas.providers.projudi_tjgo.timeout', 60))))
            ->withHeaders(['User-Agent' => (string) config('consultas.providers.projudi_tjgo.user_agent')]);
        try {
            $params = ['PaginaAtual' => '2', 'PosicaoPaginaAtual' => '0', 'a' => substr($numero, 0, 15)];
            $r = $http->get($url, $params);
            $xml = $r->successful() ? $this->xml($r->body(), '74') : null;
            $processos = $xml?->xpath('/resposta/processos/dadosProcesso') ?? [];
            if (count($processos) !== 1) {
                return $vazio;
            }
            $p = $processos[0];
            if ((string) $p->numero !== $numero || (string) $p->outrasInformacoes->segredoJustica !== 'Não'
                || trim((string) $p->outrasInformacoes->status) === ''
                || ! preg_match('/^\d+$/', (string) $p->idProcesso)
                || ! preg_match('/^\d+$/', (string) $p->hashProcesso)) {
                return $vazio;
            }
            $provas = [$this->prova($r, $url, $params, 'dados públicos XML')];
            $params = ['PaginaAtual' => '6', 'a' => (string) $p->idProcesso, 'b' => (string) $p->hashProcesso];
            $r = $http->get($url, $params);
            $xml = $r->successful() ? $this->xml($r->body(), '77') : null;
            if (! $xml || count($xml->xpath('/resposta/responsaveis')) !== 1) {
                return $vazio;
            }
            $magistrados = [];
            foreach ($xml->responsaveis->responsavel as $responsavel) {
                $cargo = trim((string) $responsavel->cargo);
                $nome = trim((string) $responsavel->nome);
                if ($nome === '') {
                    continue;
                }
                if (preg_match('/Relator/iu', $cargo)) {
                    $magistrados['relator'] ??= $nome;
                } elseif (preg_match('/^(Ju[íi]z|Magistrad)/iu', $cargo) && ! preg_match('/Leig/iu', $cargo)) {
                    $magistrados['juiz'] ??= $nome;
                }
            }
            $provas[] = $this->prova($r, $url, $params, 'responsáveis públicos XML');

            return ['magistrados' => $magistrados, 'paginas' => $provas];
        } catch (\Throwable) {
            return $vazio;
        }
    }

    private function xml(string $corpo, string $operacao): ?SimpleXMLElement
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $corpo)) {
            return null;
        }
        $anterior = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($corpo, SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }

        return $xml && $xml->getName() === 'resposta' && (string) $xml['operacao'] === $operacao
            && (string) $xml['versao'] === '1' ? $xml : null;
    }

    private function prova($r, string $url, array $params, string $titulo): array
    {
        $corpo = mb_check_encoding($r->body(), 'UTF-8') ? $r->body()
            : mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1');

        return ['sigla' => 'TJGO', 'titulo' => 'TJGO — '.$titulo, 'url' => $url,
            'metodo' => 'GET', 'params' => $params, 'http' => $r->status(),
            'bytes' => strlen($r->body()), 'sha256' => hash('sha256', $r->body()),
            'html' => '<pre>'.htmlspecialchars($corpo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</pre>'];
    }
}
