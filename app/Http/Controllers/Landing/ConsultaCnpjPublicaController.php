<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Rules\TelefoneBr as RegraTelefoneBr;
use App\Services\Publico\ConsultaCnpjPublicaService;
use App\Services\Publico\RemocaoSocioPublico;
use App\Support\Cnpj;
use App\Support\CsvExport;
use App\Support\HoraBr;
use App\Support\Marca;
use App\Support\MunicipiosIbge;
use App\Support\PdfReport;
use App\Support\Seo\RastreadorVerificado;
use App\Support\TelefoneBr;
use App\Support\TextoOficial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * Consulta CNPJ pública. Diferente das outras páginas da landing, esta NÃO redireciona quem está
 * logado para o dashboard: é uma ferramenta, não uma página de venda, e mandar o usuário embora no
 * meio de uma consulta é perder a consulta.
 */
class ConsultaCnpjPublicaController extends Controller
{
    private const THEME = 'theme-default';

    public function __construct(
        private readonly ConsultaCnpjPublicaService $service,
        private readonly RastreadorVerificado $rastreador,
    ) {}

    /**
     * Formulário. `?cnpj=` vira redirect para a URL canônica — o resultado precisa de endereço
     * próprio para ser compartilhável, indexável e recarregável.
     */
    public function index(Request $request)
    {
        $bruto = $request->query('cnpj');
        $bruto = is_string($bruto) ? trim($bruto) : '';
        $informado = Cnpj::digitos($bruto);

        if ($informado !== '' && Cnpj::valido($informado)) {
            return redirect()->route('consulta.show', ['cnpj' => $informado]);
        }

        return $this->pagina('paginas.consulta', [
            'title' => 'Consulta CNPJ grátis | Cartão CNPJ, sócios e regime tributário, '.Marca::nome(),
            'description' => 'Consulte qualquer CNPJ do Brasil de graça: razão social, situação cadastral, CNAEs, quadro societário, regime tributário e histórico do Simples. Exporte em PDF, CSV ou JSON.',
            'canonical' => Marca::url('/consulta'),
        ], [
            // Gate no valor BRUTO, não no só-dígitos: `Cnpj::digitos('empresa xyz')` é `''`, e
            // gatilhado pelo filtrado a página recarregava com o campo limpo e nenhuma mensagem —
            // quem digitou nome em vez de número não fazia ideia do que aconteceu.
            'erro' => $bruto !== '' ? 'CNPJ inválido. Informe os 14 dígitos.' : null,
            'cnpjInformado' => $informado,
        ]);
    }

    public function show(Request $request, string $cnpj)
    {
        if ($adiada = $this->adiarRoboSemOrcamento($request, $cnpj)) {
            return $adiada;
        }

        $resultado = $this->service->consultar($cnpj);

        if ($resultado['status'] === 'nao_encontrado') {
            return $this->pagina('paginas.consulta', [
                'title' => 'CNPJ '.Cnpj::formatar($cnpj).' não encontrado: '.Marca::nome(),
                'description' => 'A base da Receita Federal não tem registro para este CNPJ.',
                'canonical' => Marca::url('/consulta'),
                // Página sem conteúdo não entra no índice: 60 milhões de URLs possíveis, e só as
                // que existem de fato merecem ser rastreadas.
                'robots' => 'noindex,follow',
            ], [
                'erro' => 'A Receita Federal não tem registro para o CNPJ '.Cnpj::formatar($cnpj).'.',
                'cnpjInformado' => $cnpj,
            ], status: 404);
        }

        if ($resultado['status'] === 'indisponivel') {
            return $this->pagina('paginas.consulta', [
                'title' => 'Consulta CNPJ temporariamente indisponível, '.Marca::nome(),
                'description' => 'A origem da Receita Federal não respondeu.',
                'canonical' => Marca::url('/consulta'),
                'robots' => 'noindex,follow',
            ], [
                // "Não respondeu" não é "nada consta". Dizer que a empresa não existe porque a
                // origem caiu é o erro que produz decisão errada do outro lado da tela.
                'erro' => 'A base da Receita Federal não respondeu agora. Tente de novo em alguns minutos, o CNPJ não foi descartado.',
                'cnpjInformado' => $cnpj,
            ], status: 503);
        }

        $dados = $this->service->paraVisitante($resultado['dados']);
        $nome = $dados['razao_social'] ?? Cnpj::formatar($cnpj);

        // Quem cria conta a partir deste dossiê cai na consulta com o CNPJ preenchido. Robô de
        // buscador não tem sessão que chegue a um cadastro; não vale a escrita.
        if (! $this->rastreador->pareceRobo($request)) {
            \App\Support\Publico\ConsultaPretendida::guardar($cnpj);
        }

        return $this->pagina('paginas.consulta', [
            'title' => $nome.', CNPJ '.Cnpj::formatar($cnpj).' | '.Marca::nome(),
            'description' => $this->resumo($dados),
            'canonical' => Marca::url('/consulta/'.$cnpj),
            'og_type' => 'article',
        ], [
            'dados' => $dados,
            'telefones' => $this->telefonesDoCadastro($dados),
            'camposEndereco' => $this->camposEndereco($dados['endereco'] ?? []),
            'consultadoEm' => $resultado['consultado_em'],
            'cnpjInformado' => $cnpj,
        ]);
    }

    /** @return array<string, string> Campos para a tela. O cadastro e os arquivos mantêm a grafia de origem. */
    private function camposEndereco(array $endereco): array
    {
        $numero = trim((string) ($endereco['numero'] ?? ''));
        $uf = strtoupper(trim((string) ($endereco['uf'] ?? '')));
        $municipio = trim((string) ($endereco['municipio'] ?? ''));
        $cep = trim((string) ($endereco['cep'] ?? ''));
        $complemento = TextoOficial::transcricao($endereco['complemento'] ?? null);

        // Quando há várias torres com salas, quebre antes da segunda em diante.
        // Preserve o prefixo da primeira e todos os identificadores, inclusive "TIII".
        if ($complemento !== null) {
            $torres = preg_split('/(?=\b(?:TORRE|T)\s*(?:[IVXLCDM]+|\d+)\s+(?:SL|SALAS?)\b)/iu', $complemento);
            if ($torres && count($torres) >= 3) {
                $prefixo = array_shift($torres);
                $complemento = $prefixo.implode("\n", array_map('trim', $torres));
            }
        }

        return array_filter([
            'tipo' => TextoOficial::nomeProprio($endereco['tipo_logradouro'] ?? null),
            'logradouro' => TextoOficial::transcricao($endereco['logradouro'] ?? null),
            'numero' => in_array(mb_strtoupper($numero), ['SN', 'S/N', 'S.N.', 'SEM NUMERO', 'SEM NÚMERO'], true)
                ? 'Sem número' : $numero,
            'complemento' => $complemento,
            'bairro' => TextoOficial::nomeProprio($endereco['bairro'] ?? null),
            'municipio' => MunicipiosIbge::canonico($uf, $municipio) ?? $municipio,
            'uf' => $uf,
            'cep' => preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $cep),
        ], 'filled');
    }

    /** @return array<string, string> Número para discagem internacional => número para leitura. */
    private function telefonesDoCadastro(array $dados): array
    {
        $telefones = [];
        foreach (['telefone_1', 'telefone_2'] as $campo) {
            $numero = $dados[$campo] ?? null;
            if (is_int($numero)) {
                $numero = (string) $numero;
            }

            // Validar antes de formatar evita completar um cadastro antigo com um nono dígito.
            if (blank($numero) || validator(['telefone' => $numero], ['telefone' => new RegraTelefoneBr])->fails()) {
                continue;
            }

            $telefones['+55'.TelefoneBr::canonico($numero)] = TelefoneBr::formatar($numero);
        }

        return $telefones;
    }

    /**
     * Pedido LGPD (art. 18) de quem aparece como sócio pessoa física nesta página. Desde 11/12/2026
     * o nome sai na hora desta página e das filiais (só das páginas públicas); o operador pode
     * desfazer em `/app/admin/remocoes-lgpd`. A lista oferece só os sócios PF DESTE CNPJ: pedido
     * para nome que não está no quadro não tem o que remover.
     */
    public function remocao(Request $request, string $cnpj)
    {
        $socios = $this->sociosPessoaFisica($cnpj);

        return $this->pagina('paginas.consulta-remocao', [
            'title' => 'Pedido de remoção de dados de sócio: CNPJ '.Cnpj::formatar($cnpj).' | '.Marca::nome(),
            'description' => 'Canal para o titular pedir a remoção do próprio nome da página pública deste CNPJ.',
            'canonical' => Marca::url('/consulta/'.$cnpj.'/remocao'),
            'robots' => 'noindex,nofollow',
        ], [
            'cnpj' => $cnpj,
            'socios' => $socios,
        ]);
    }

    public function solicitarRemocao(Request $request, string $cnpj, RemocaoSocioPublico $remocoes)
    {
        // Reenvio de quem já saiu (o nome não está mais na lista da página): confirma de novo
        // em vez de acusar "não é sócio deste CNPJ".
        $pedido = is_string($request->input('socio')) ? \App\Services\Rfb\NomeCanonico::normalizar($request->input('socio')) : '';
        if ($pedido !== '' && in_array($pedido, $remocoes->ocultos($cnpj), true)) {
            return redirect()->route('consulta.remocao', ['cnpj' => $cnpj])->with('remocao_enviada', true);
        }

        $socios = $this->sociosPessoaFisica($cnpj);
        $dados = $request->validate([
            'socio' => ['required', 'string', Rule::in($socios)],
            'solicitante_nome' => ['required', 'string', 'min:3', 'max:200'],
            'solicitante_email' => ['required', 'email', 'max:200'],
            'relacao' => ['required', Rule::in(['titular', 'representante'])],
            'mensagem' => ['nullable', 'string', 'max:2000'],
            'declaracao' => ['accepted'],
        ], [
            'socio.in' => 'Escolha um dos sócios pessoa física que aparecem neste CNPJ.',
            'declaracao.accepted' => 'Confirme que o pedido é seu ou de quem você representa.',
        ]);

        $remocoes->solicitar($cnpj, $dados, $request->ip(), $request->userAgent());

        return redirect()->route('consulta.remocao', ['cnpj' => $cnpj])->with('remocao_enviada', true);
    }

    /** @return list<string> nomes dos sócios PF que a página mostra hoje (já sem os removidos) */
    private function sociosPessoaFisica(string $cnpj): array
    {
        $resultado = $this->service->consultar($cnpj);

        if ($resultado['status'] !== 'sucesso') {
            abort($resultado['status'] === 'indisponivel' ? 503 : 404);
        }

        return collect($this->service->paraVisitante($resultado['dados'])['qsa'] ?? [])
            ->filter(fn (array $socio) => ($socio['tipo'] ?? null) === 'PF' && filled($socio['nome'] ?? null))
            ->pluck('nome')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Orçamento de chamadas à minhareceita para ROBÔS. Cada `/consulta/{cnpj}` fora do cache é uma
     * chamada a um serviço gratuito e voluntário — o mesmo que sustenta a fonte paga `cadastro` —,
     * e o sitemap de empresas oferece dezenas de milhares dessas páginas. Sem teto, um rastreio
     * derrubaria a origem (ou nos faria ser bloqueados) para os clientes pagantes junto.
     *
     * Dois baldes globais por minuto: buscador verificado por DNS e "qualquer outro robô", para que
     * um rastreador de SEO agressivo não consuma o orçamento do Googlebot. Esgotado, 503 com
     * `Retry-After`: o buscador entende como "volte depois" e desacelera, sem desindexar. Visitante
     * humano nunca passa por aqui.
     */
    private function adiarRoboSemOrcamento(Request $request, string $cnpj)
    {
        $verificado = $this->rastreador->verificado($request);

        if ((! $verificado && ! $this->rastreador->pareceRobo($request)) || $this->service->emCache($cnpj)) {
            return null;
        }

        [$balde, $limite] = $verificado
            ? ['buscador', (int) config('consultas.publico.origem_por_minuto_robos', 10)]
            : ['outros', (int) config('consultas.publico.origem_por_minuto_outros_robos', 3)];

        if ($limite > 0 && RateLimiter::attempt('consulta-publica:origem:'.$balde, $limite, fn () => true, 60)) {
            return null;
        }

        // Recusa combinada, não defeito: no log fica como NOTICE, e os 503 de verdade (origem fora) seguem como ERROR.
        $request->attributes->set(\App\Http\Middleware\LogHttpRequests::NIVEL, 'notice');

        return $this->pagina('paginas.consulta', [
            'title' => 'Consulta CNPJ temporariamente indisponível, '.Marca::nome(),
            'description' => 'Muitas consultas neste momento.',
            'canonical' => Marca::url('/consulta/'.$cnpj),
            'robots' => 'noindex,follow',
        ], [
            'erro' => 'Muitas consultas neste momento. Tente de novo em alguns minutos.',
            'cnpjInformado' => $cnpj,
        ], status: 503)->header('Retry-After', '120');
    }

    /**
     * Export livre, sem cadastro. É o que separa esta página de um cartão CNPJ que só se lê na
     * tela: quem consulta precisa anexar ao processo, ao dossiê ou à planilha.
     */
    public function exportar(Request $request, string $cnpj, string $formato)
    {
        $resultado = $this->service->consultar($cnpj);

        if ($resultado['status'] !== 'sucesso') {
            abort($resultado['status'] === 'indisponivel' ? 503 : 404);
        }

        $dados = $this->service->paraVisitante($resultado['dados']);
        $base = 'cnpj-'.$cnpj;

        return match ($formato) {
            'json' => response()->json([
                'cnpj' => $cnpj,
                'consultado_em' => $resultado['consultado_em'],
                'origem' => 'Receita Federal (dados abertos) via minhareceita.org',
                'dados' => $dados,
            ], 200, [
                'Content-Disposition' => 'attachment; filename="'.$base.'.json"',
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),

            'csv' => CsvExport::download(
                $base.'.csv',
                ['Bloco', 'Campo', 'Valor'],
                $this->service->linhasExport($dados),
            ),

            'pdf' => PdfReport::render('reports.consulta-cnpj-publica', [
                'dados' => $dados,
                'cnpj' => $cnpj,
                'cnpjFormatado' => Cnpj::formatar($cnpj),
                'emitidoEm' => HoraBr::agora(),
                'hashDoc' => PdfReport::hashDocumento('consulta-cnpj-publica', $cnpj, $resultado['consultado_em']),
            ])->download($base.'.pdf'),

            default => abort(404),
        };
    }

    /**
     * Meta description do resultado. Montada do dado real (não de template genérico) porque é ela
     * que aparece no buscador — e uma descrição igual em toda página é uma página só para o Google.
     */
    private function resumo(array $dados): string
    {
        $partes = array_filter([
            $dados['razao_social'] ?? null,
            $dados['situacao_cadastral'] ?? null,
            ($dados['endereco']['municipio'] ?? null) && ($dados['endereco']['uf'] ?? null)
                ? $dados['endereco']['municipio'].'/'.$dados['endereco']['uf']
                : null,
            $dados['regime_tributario'] ?? null,
            ($dados['cnaes'][0]['descricao'] ?? null),
        ]);

        return \Illuminate\Support\Str::limit(implode(' · ', $partes), 155);
    }

    /**
     * Navegação do SPA (`spa.js`) faz `app.innerHTML = resposta`, então o que ela pede precisa vir
     * só com o miolo. Devolvendo o layout inteiro, o documento completo — header, footer e tudo —
     * entrava DENTRO do `<main id="app">` que já existia: era daí que saíam os dois headers e os
     * dois rodapés depois de navegar para uma consulta. Mesmo contrato do `renderLanding()` da
     * `LandingPageController`.
     */
    private function pagina(string $view, array $seo, array $dados = [], int $status = 200)
    {
        if (request()->ajax()) {
            // `$seo` vai junto porque no swap parcial não existe `<head>` novo: sem isso o título
            // da aba e o canonical continuam os do CNPJ anterior depois de um Voltar. A view
            // emite os dois num elemento oculto e o `spa.js` aplica.
            return response()->view("landing_page.$view", array_merge($dados, ['seo' => $seo]), $status);
        }

        return response()->view('landing_page.layouts.public', array_merge([
            'initialView' => $view,
            'themeClass' => self::THEME,
            'seo' => $seo,
        ], $dados), $status);
    }
}
