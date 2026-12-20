<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeLegado\PonteNavegadorPje;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * PJe 1.x dos tribunais que publicam SÓ o PJe na consulta pública e o mesmo formulário do TJCE —
 * por número e por CPF/CNPJ. Um portal = uma entrada em `consultas.providers.pje_legado.portais`
 * (sigla, segmento, host e contexto por grau, graus com busca por documento); tribunal novo da
 * mesma tela é config, não classe.
 *
 * Medido em 14/11/2026, do egresso de produção, R$ 0,00 (docs/provedores/tribunais/estados.md):
 * AP, MA e RO, nos dois graus, devolveram ao CNPJ do Banco do Brasil 30 linhas com o aviso de corte
 * e o captcha desligado. PE tem a mesma tela atrás do AWS WAF, que desafia só o IP de datacenter
 * (`202` vazio em todo pedido direto; 6/6 `200` pelo residencial, sem token): portal com
 * `via_proxy_residencial: true` sai pelo residencial, numa sessão pegajosa por pesquisa.
 *
 * Slug: `{tribunal}-pje/{caderno}` (`tjap-pje/primeiro-grau`). Núcleo: {@see PjeLegadoDocumentoProvider}.
 */
class PjeLegadoPortaisProvider extends PjeLegadoDocumentoProvider
{
    private string $portal = '';

    public function nome(): string
    {
        return 'pje_legado';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->portal = preg_match('/^([a-z0-9]+)-pje\//', $slug, $m) ? $m[1] : '';

        if ($this->portal === '' || ! is_array(config('consultas.providers.'.$this->chaveConfig()))) {
            return $this->resposta('fatal', 'Tribunal sem portal `pje_legado` configurado.');
        }

        // Inclui o tempo de fila do próprio portal. Abrir a ficha não reinicia o orçamento.
        $tempo = (int) ($this->cfgPortal()['prazo_ponte_s'] ?? 0);
        $this->prazoNavegador = $tempo > 0 ? microtime(true) + $tempo : null;
        if (($this->cfgPortal()['habilitado'] ?? false) && ! $this->aguardarRitmo()) {
            return $this->resposta('retry', "O {$this->sigla()} limita o ritmo de consultas; tente de novo em instantes.");
        }

        $this->sessaoNavegador = null;
        $desafios = 0;
        try {
            $r = parent::consultar($slug, $params);
        } finally {
            // Uma aba por consulta (todas as fatias e fichas na mesma sessão); fecha ao terminar.
            if ($this->sessaoNavegador !== null) {
                $ponte = app(PonteNavegadorPje::class);
                $desafios = $ponte->desafiosResolvidos($this->sessaoNavegador);
                $ponte->fechar($this->sessaoNavegador);
            }
        }

        // Token de desafio do Cloudflare (TJPB) sai do NOSSO caixa: vai no `price` com `billable: false`,
        // que o `RegistroCustoProvedor` grava como gasto nosso. Origem continua não faturando.
        if ($desafios > 0) {
            $custo = $desafios * (float) config('consultas.providers.pje_legado.custo_desafio', 0.04);
            $r = new RespostaProvider($r->status, $r->httpCode, $r->raw, $r->mensagem, false,
                round((float) ($r->price ?? 0) + $custo, 2), $r->paginas, $r->origemRespondeu);
        }

        return $r;
    }

    private ?string $sessaoNavegador = null;

    private ?float $prazoNavegador = null;

    /**
     * Uma consulta por `intervalo_minimo_s` no sistema inteiro (todos os workers), para o portal que
     * recusa rajada — o Akamai do TRF3 fechou a aba depois de ~3 pesquisas seguidas e aceitou uma a
     * cada ~3 min (15/11/2026). Espera até `espera_ritmo_max_s` pela vez; depois disso, `retry` sem
     * tocar a origem. Portal sem intervalo passa direto.
     */
    private function aguardarRitmo(): bool
    {
        $intervalo = (int) ($this->cfgPortal()['intervalo_minimo_s'] ?? 0);
        if ($intervalo <= 0) {
            return true;
        }
        $chave = 'pje_legado:ritmo:'.$this->portal;
        $limite = microtime(true) + max(0, (int) ($this->cfgPortal()['espera_ritmo_max_s'] ?? 0));
        while (! Cache::add($chave, 1, $intervalo)) {
            if (microtime(true) >= $limite) {
                return false;
            }
            usleep(2_000_000);
        }

        return true;
    }

    /**
     * Portal com `via_navegador: true` (TRF3, 15/11/2026): o Akamai da origem segura o TLS de quem não
     * é navegador, então as requisições saem pela ponte `rpa/pje-transporte`, `fetch` dentro do Chrome
     * honesto. O protocolo (formulário, relação, fatias) continua todo aqui.
     */
    protected function transporteNavegador(array $instancia): ?\Closure
    {
        if (! ($this->cfgPortal()['via_navegador'] ?? false)) {
            return null;
        }
        $this->sessaoNavegador ??= Str::random(10);
        $sessao = $this->sessaoNavegador;
        $espera = max(10, (int) ($this->cfgPortal()['timeout'] ?? 60) + 15);

        $prazo = $this->prazoNavegador;
        $limiteTarefas = $this->cfgPortal()['limite_tarefas_ponte'] ?? null;

        return fn (string $url, ?array $params) => app(PonteNavegadorPje::class)
            ->requisitar($sessao, $url, $params === null ? null : http_build_query($params), $espera, $prazo, $limiteTarefas);
    }

    protected function transporte(array $instancia, string $base, array $cabecalhos): array
    {
        if (! ($this->cfgPortal()['via_proxy_residencial'] ?? false)) {
            return parent::transporte($instancia, $base, $cabecalhos);
        }

        // Sessão pegajosa: o formulário RichFaces e o POST da pesquisa saem pelo MESMO IP.
        return ['sessao' => 'pje'.bin2hex(random_bytes(5)), 'cabecalhos' => [], 'cookies' => []];
    }

    /** @return array<string, mixed> */
    private function cfgPortal(): array
    {
        return (array) config('consultas.providers.'.$this->chaveConfig(), []);
    }

    protected function instancias(): array
    {
        $out = [];
        foreach ((array) ($this->cfgPortal()['graus'] ?? []) as $caderno => $g) {
            $grau = $caderno === 'segundo-grau' ? 2 : 1;
            $out["{$this->portal}-pje/{$caderno}"] = [
                'grau' => $grau,
                'contexto' => (string) ($g['contexto'] ?? ''),
                'url' => (string) ($g['url'] ?? ''),
                'ponto' => "{$this->portal}_pje_".str_replace('-', '_', $caderno),
            ];
        }

        return $out;
    }

    protected function chaveConfig(): string
    {
        return 'pje_legado.portais.'.$this->portal;
    }

    protected function segmento(): string
    {
        return (string) ($this->cfgPortal()['segmento'] ?? '');
    }

    protected function sigla(): string
    {
        return strtoupper($this->portal);
    }

    /** Cada grau declara o próprio host; não há URL do portal inteiro. */
    protected function urlPadrao(): string
    {
        return '';
    }

    protected function grausComDocumento(): array
    {
        return array_values(array_map('intval', (array) ($this->cfgPortal()['graus_documento'] ?? [])));
    }
}
