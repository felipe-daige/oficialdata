<?php

namespace App\Services\Rpa;

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\PortalTransparencia\EndpointCgu;
use App\Services\Consultas\Providers\GeoSampaProvider;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Support\Facades\Http;

/** Dados públicos sem alvo/solver/emissão. Usa o vigia compartilhado, nunca gates comerciais. */
class CanariosHttpPublicos
{
    public const INTERVALO_MINUTOS = 360;

    /** @return array<string, array<string, mixed>> contrato de cada entrada/camada, sem segredos */
    public static function catalogo(): array
    {
        $alvos = [
            'http_siam' => ['rotulo' => 'SIAM · formulário público', 'provider' => 'siam',
                'config' => 'consultas.providers.siam.base_url', 'caminho' => '/index.jsp',
                'campos' => ['cpf_cnpj', 'cpf_cnpj_emp'], 'tipo' => 'formulario'],
            'http_spu' => ['rotulo' => 'SPU · entrada pública CPF/CNPJ', 'provider' => 'spu_cadastro',
                'config' => 'consultas.providers.spu_cadastro.base_url', 'caminho' => '/Cadastro/Cad_ConsPedido.asp',
                'campos' => ['SelRIP', 'TextRip'], 'opcoes' => ['SelRIP' => ['CPF', 'CNPJ']], 'tipo' => 'formulario'],
            'http_datageo' => ['rotulo' => 'DataGEO · áreas contaminadas CETESB', 'provider' => 'datageo',
                'config' => 'consultas.providers.datageo.base_url', 'tipo' => 'wfs',
                'camada' => 'datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO',
                'campos' => ['Razao_Social', 'Municipio', 'Classificacao_Atual', 'MGEOM']],
            // CAR: a camada de MG representa as 27 (mesmo GeoServer, mesmo esquema). 20/10/2026.
            'http_sicar' => ['rotulo' => 'SICAR · WFS de imóveis do CAR', 'provider' => 'sicar_wfs',
                'config' => 'consultas.providers.sicar_wfs.base_url', 'tipo' => 'wfs',
                'camada' => 'sicar:sicar_imoveis_mg',
                'campos' => ['cod_imovel', 'status_imovel', 'area', 'condicao', 'municipio', 'm_fiscal', 'tipo_imovel', 'geo_area_imovel']],
            'http_siare' => ['rotulo' => 'SIARE MG · formulário de protesto', 'provider' => 'siare_mg',
                'config' => 'consultas.providers.siare_mg.base_url', 'query' => ['ACAO' => 'VISUALIZAR'],
                'campos' => ['ACAO', 'identificacao', 'numeroIdentificacao'], 'tipo' => 'formulario',
                'opcoes_rotulos' => ['identificacao' => ['CPF', 'CNPJ']], 'ipv4' => true],
            'http_inpi' => ['rotulo' => 'INPI · sessão anônima e formulário titular', 'provider' => 'inpi_pepi',
                'config' => 'consultas.providers.inpi_pepi.base_url', 'caminho' => '/jsp/marcas/Pesquisa_titular.jsp',
                'preparar_caminho' => '/servlet/LoginController?action=login',
                'campos' => ['cpf_cgc_numINPI', 'nomeTitular', 'registerPerPage', 'Action', 'precisao', 'tipoPesquisa'],
                'tipo' => 'formulario'],
        ];
        // Portas das certidões próprias (20/10/2026): a página de entrada que o próprio robô abre antes
        // de enviar. Campos medidos num GET de cada origem nesse dia; o captcha nunca é resolvido.
        foreach (['tjsp' => 'TJSP', 'tjms' => 'TJMS', 'tjal' => 'TJAL'] as $tribunal => $sigla) {
            $alvos['http_saj_'.$tribunal] = ['rotulo' => $sigla.' · formulário de certidão (e-SAJ)', 'provider' => 'saj_certidoes',
                'config' => 'consultas.providers.saj_certidoes.portais.'.$tribunal, 'caminho' => '/sco/abrirCadastro.do',
                // Sem `form_id`: o form do e-SAJ se identifica por `name`, e o canário compara `id`.
                'slugs' => ['saj-certidoes/'.$tribunal.'/pedido'], 'tipo' => 'formulario',
                'campos' => ['entity.cdModelo', 'entity.tpPessoa', 'entity.nmPesquisa', 'entity.nuCpfFormatado', 'entity.nuCnpjFormatado']];
        }
        $alvos += [
            'http_bombeiros_sp' => ['rotulo' => 'Bombeiros SP · pesquisa de AVCB', 'provider' => 'bombeiros_sp',
                'config' => 'consultas.providers.bombeiros_sp.base_url', 'caminho' => '/Publico/PesquisarAVCBLogradouro.aspx',
                'form_id' => 'form1', 'tipo' => 'formulario',
                'campos' => ['__VIEWSTATE', 'MunicipioPesquisa', 'txtLogradouroPesquisa', 'txtNumero', 'Captcha$txtCaptcha']],
            'http_cadin_sp' => ['rotulo' => 'CADIN SP · pesquisa de débito', 'provider' => 'cadin_sp',
                'config' => 'consultas.providers.cadin_sp.base_url', 'caminho' => '/Pesq_Deb.aspx',
                'form_id' => 'Form1', 'tipo' => 'formulario', 'campos' => ['__VIEWSTATE', 'txt_CNPJ', 'cmd_Pesq'],
                'regex' => '/CaptchaImage\.aspx\?guid=/i'],
            'http_cnj_improbidade' => ['rotulo' => 'CNJ · consulta de improbidade', 'provider' => 'cnj_improbidade',
                'config' => 'consultas.providers.cnj_improbidade.base_url', 'caminho' => '/consultar_requerido.php',
                'form_id' => 'frmConsulta', 'tipo' => 'formulario', 'campos' => ['tipoPessoa', 'num_cpf_cnpj', 'nom_requerido']],
            'http_stj_certidao' => ['rotulo' => 'STJ · emissão de certidão', 'provider' => 'stj_certidoes',
                'config' => 'consultas.providers.stj_certidoes.url', 'caminho' => '/processo/certidao/emitir',
                'tipo' => 'formulario', 'campos' => ['certidaoTipo', 'parteNome', 'parteCPF', 'parteCNPJ']],
            'http_tjrs_certidao' => ['rotulo' => 'TJRS · alvará de folha corrida', 'provider' => 'tjrs_certidoes',
                'config' => 'consultas.providers.tjrs_certidoes.url', 'caminho' => '/proc/alvara/',
                'form_id' => 'alvara', 'tipo' => 'formulario', 'campos' => ['tipoDocumento', 'tipoPessoa', 'nome', 'cpf', 'cnpj'],
                'regex' => '/gera_alvara\.php/'],
        ];
        foreach ([1 => 'primeiro', 2 => 'segundo'] as $grau => $nome) {
            $alvos['http_trf1_'.$grau.'g'] = ['rotulo' => 'TRF1 · formulário '.$grau.'º grau',
                'provider' => 'trf1_pje', 'config' => 'consultas.providers.trf1_pje.url_'.$nome.'_grau',
                'habilitado_config' => 'consultas.providers.trf1_pje.habilitado',
                'caminho' => '/consultapublica/ConsultaPublica/listView.seam', 'ipv4' => true,
                'campos' => ['fPP', 'fPP:dpDec:documentoParte', 'javax.faces.ViewState'],
                'form_id' => 'fPP', 'tipo' => 'formulario',
                'regex' => '/function\s+executarReCaptcha\s*\(\)\s*\{\s*if\s*\(false\)/'];
        }
        $geo = GeoSampaProvider::camadasParaCanario();
        $camadas = [$geo['lote'] => ['rotulo' => 'GeoSampa · lote compartilhado', 'slugs' => array_keys($geo['fontes']),
            'campos' => ['ge_poligono', 'cd_setor_fiscal', 'cd_quadra_fiscal', 'cd_lote']]];
        foreach ($geo['fontes'] as $slug => $entradas) {
            foreach ($entradas as $entrada) {
                $camada = $entrada['camada'];
                $camadas[$camada]['rotulo'] = 'GeoSampa · '.$entrada['rotulo'];
                $camadas[$camada]['slugs'][] = $slug;
                $camadas[$camada]['campos'] = array_values(array_unique(array_merge($camadas[$camada]['campos'] ?? [],
                    [$entrada['geometria']], match ($entrada['filtro'] ?? '') {
                        'sql' => ['cd_setor_fiscal', 'cd_quadra_fiscal', 'cd_lote'],
                        'sql_lote_fiscal' => ['cd_setor_fiscal', 'cd_quadra_fiscal', 'cd_lote_fiscal'],
                        'sql_concatenado' => ['cd_sql_imovel_notificado'],
                        default => [],
                    })));
            }
        }
        foreach ($camadas as $camada => $spec) {
            $alvos['http_gs_'.substr(hash('sha256', $camada), 0, 12)] = $spec + [
                'provider' => 'geosampa', 'config' => 'consultas.providers.geosampa.base_url',
                'tipo' => 'wfs', 'camada' => $camada,
            ];
        }

        foreach (EndpointCgu::cases() as $endpoint) {
            $campos = match ($endpoint->familia()) {
                'ceis_cnep' => ['pessoa.cpfFormatado' => 'string', 'pessoa.cnpjFormatado' => 'string',
                    'tipoSancao.descricaoPortal' => 'string', 'orgaoSancionador.nome' => 'string'],
                'cepim' => ['pessoaJuridica.cnpjFormatado' => 'string', 'motivo' => 'string', 'convenio.codigo' => 'string'],
                'ceaf' => ['pessoa.cpfFormatado' => 'string', 'punicao.nomePunido' => 'string', 'tipoPunicao.descricao' => 'string'],
                'leniencia' => ['orgaoResponsavel' => 'string', 'situacaoAcordo' => 'string', 'sancoes' => 'array'],
            };
            $alvos['http_cgu_'.$endpoint->chaveFonte()] = ['rotulo' => 'CGU · '.$endpoint->chaveFonte(),
                'provider' => 'portal_transparencia', 'slugs' => [$endpoint->value],
                'config' => 'consultas.providers.portal_transparencia.base_url', 'caminho' => '/'.$endpoint->path(),
                'tipo' => 'cgu', 'campos_tipados' => $campos];
        }
        foreach (TribunalCnj::siglas() as $sigla) {
            $alias = strtolower($sigla);
            $alvos['http_datajud_'.$alias] = ['rotulo' => 'DataJud · '.$sigla,
                'provider' => 'datajud', 'config' => 'consultas.providers.datajud.base_url',
                'caminho' => '/api_publica_'.$alias.'/_search', 'tipo' => 'datajud', 'metodo' => 'POST'];
        }

        // Falha confirmada tira as fontes do alvo da venda (`PortaDeVenda`, decisão de 20/10/2026).
        // DataJud fica de fora: os 58 índices alimentam as mesmas fontes, e um índice ruim
        // derrubaria a consulta de todos os tribunais.
        foreach ($alvos as $id => $spec) {
            $alvos[$id]['derruba_venda'] = $spec['tipo'] !== 'datajud';
        }

        return $alvos;
    }

    /** A execução de revenda/desligada não mantém expectativa artificial de relato próprio. */
    public static function fontesPorAlvo(FonteRegistry $registry): array
    {
        $mapa = [];
        foreach (self::catalogo() as $id => $spec) {
            if (isset($spec['habilitado_config']) && ! config($spec['habilitado_config'], false)) {
                $mapa[$id] = [];

                continue;
            }
            $mapa[$id] = array_values(array_map(fn ($f) => $f->chave(), array_filter($registry->todas(),
                fn ($f) => $f->provider() === $spec['provider']
                    && (! isset($spec['slugs']) || in_array($f->slug(), $spec['slugs'], true)))));
        }

        return $mapa;
    }

    public function medir(array $spec): array
    {
        $base = rtrim((string) config($spec['config']), '/');
        if (! in_array(parse_url($base, PHP_URL_SCHEME), ['http', 'https'], true) || ! parse_url($base, PHP_URL_HOST)) {
            return ['estado' => 'CONFIGURACAO_INVALIDA', 'http' => 0];
        }
        $query = $spec['tipo'] === 'wfs' ? [
            'service' => 'WFS', 'version' => '2.0.0', 'request' => 'DescribeFeatureType',
            'typeName' => $spec['camada'], 'outputFormat' => 'application/json',
        ] : ($spec['tipo'] === 'cgu' ? ['pagina' => 1] : ($spec['query'] ?? []));
        $credencial = in_array($spec['tipo'], ['cgu', 'datajud'], true);
        $chave = $credencial ? trim((string) config('consultas.providers.'.$spec['provider'].'.api_key')) : '';
        if ($credencial && ($chave === '' || parse_url($base, PHP_URL_SCHEME) !== 'https')) {
            return ['estado' => 'CONFIGURACAO_INVALIDA', 'http' => 0];
        }
        try {
            $timeout = $spec['tipo'] === 'datajud'
                ? min(45, max(5, (int) config('consultas.providers.datajud.timeout', 30))) : 15;
            $fim = microtime(true) + $timeout;
            $http = Http::connectTimeout(5)->timeout($timeout)->withUserAgent('Mozilla/5.0')
                ->withOptions(['allow_redirects' => false, 'stream' => true, 'read_timeout' => 5]);
            if ($spec['ipv4'] ?? false) {
                $http = $http->withOptions(['force_ip_resolve' => 'v4']);
            }
            if ($credencial) {
                $http = $http->acceptJson()->withHeaders($spec['tipo'] === 'datajud'
                    ? ['Authorization' => 'APIKey '.$chave] : ['chave-api-dados' => $chave]);
            }
            $url = $base.($spec['caminho'] ?? '');
            if (isset($spec['preparar_caminho'])) {
                // Jar efêmero do próprio canário. Não lê/regrava a sessão de consultas ou navegador.
                $http = $http->withOptions(['cookies' => new \GuzzleHttp\Cookie\CookieJar])
                    ->withHeaders(['Referer' => $url]);
                $entrada = $http->get($base.$spec['preparar_caminho']);
                if ($entrada->status() !== 200) {
                    return self::interpretar($spec, $entrada->status(), '');
                }
                $entrada->toPsrResponse()->getBody()->close();
                if (microtime(true) >= $fim) {
                    return ['estado' => 'ERRO_REDE', 'http' => 0];
                }
                $http = $http->timeout(max(1, $fim - microtime(true)));
            }
            $resposta = $spec['tipo'] === 'datajud'
                ? $http->post($url, ['size' => 0, 'query' => ['match_none' => (object) []]])
                : $http->get($url, $query);
            $stream = $resposta->toPsrResponse()->getBody();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $corpo = '';
            while (! $stream->eof() && strlen($corpo) <= 262144) {
                if (microtime(true) > $fim) {
                    return ['estado' => 'ERRO_REDE', 'http' => $resposta->status()];
                }
                try {
                    $trecho = $stream->read(min(16384, 262145 - strlen($corpo)));
                } catch (\RuntimeException) {
                    // Origem que entrega a página e prende a conexão aberta (TRF1, 2026-10-16): o que
                    // chegou só aprova se provar o contrato inteiro; corte antes disso é rede.
                    $lido = self::interpretar($spec, $resposta->status(), $corpo);

                    return $lido['estado'] === 'VIVO' ? $lido : ['estado' => 'ERRO_REDE', 'http' => $resposta->status()];
                }
                if ($trecho === '') {
                    break;
                }
                $corpo .= $trecho;
            }

            return self::interpretar($spec, $resposta->status(), $corpo);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return ['estado' => 'ERRO_REDE', 'http' => 0];
        } catch (\Throwable) {
            return ['estado' => 'INDEFINIDO', 'http' => 0];
        }
    }

    public static function interpretar(array $spec, int $http, string $corpo): array
    {
        $base = ['http' => $http];
        if ($http === 401 || ($spec['tipo'] === 'datajud' && $http === 403)) {
            return $base + ['estado' => 'AUTENTICACAO_RECUSADA'];
        }
        if (in_array($http, [202, 403, 429], true)) {
            return $base + ['estado' => 'BLOQUEADO'];
        }
        if ($http !== 200) {
            return $base + ['estado' => $http >= 500 || $http === 0 ? 'ERRO_REDE' : 'CONTRATO_ALTERADO'];
        }
        if (strlen($corpo) > 262144 || trim($corpo) === '') {
            return $base + ['estado' => 'CONTRATO_ALTERADO'];
        }
        if ($spec['tipo'] === 'datajud') {
            $dados = json_decode($corpo);
            if (($dados->timed_out ?? null) === true
                || (is_int($dados->_shards->failed ?? null) && $dados->_shards->failed > 0)) {
                return $base + ['estado' => 'ERRO_REDE']; // falha declarada da busca, não mudança de schema
            }
            $aprovado = $dados instanceof \stdClass && ! property_exists($dados, 'error')
                && ($dados->timed_out ?? null) === false && ($dados->_shards->failed ?? null) === 0
                && ($dados->hits->hits ?? null) === [] && ($dados->hits->total->value ?? null) === 0
                && ($dados->hits->total->relation ?? null) === 'eq';

            return $base + ['estado' => $aprovado ? 'VIVO' : 'CONTRATO_ALTERADO'];
        }
        if ($spec['tipo'] === 'cgu') {
            $dados = json_decode($corpo);
            // Sem filtro: [] global não prova o schema de uma base conhecida como não vazia.
            if (! is_array($dados) || $dados === []) {
                return $base + ['estado' => 'CONTRATO_ALTERADO'];
            }
            foreach ($dados as $item) {
                if (! ($item instanceof \stdClass)) {
                    return $base + ['estado' => 'CONTRATO_ALTERADO'];
                }
                foreach ($spec['campos_tipados'] as $campo => $tipo) {
                    if (get_debug_type(data_get($item, $campo)) !== $tipo) {
                        return $base + ['estado' => 'CONTRATO_ALTERADO'];
                    }
                }
            }

            return $base + ['estado' => 'VIVO'];
        }
        if ($spec['tipo'] === 'wfs') {
            $dados = json_decode($corpo, true);
            $tipos = is_array($dados['featureTypes'] ?? null) ? $dados['featureTypes'] : [];
            $tipo = count($tipos) === 1 && is_array($tipos[0] ?? null) ? $tipos[0] : [];
            $campos = array_column(is_array($tipo['properties'] ?? null) ? $tipo['properties'] : [], 'name');
            $nome = explode(':', $spec['camada'], 2)[1] ?? $spec['camada'];
            if (($tipo['typeName'] ?? null) !== $nome) {
                return $base + ['estado' => 'CONTRATO_ALTERADO'];
            }
        } else {
            $doc = new \DOMDocument;
            $anterior = libxml_use_internal_errors(true);
            try {
                $doc->loadHTML($corpo, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                if (isset($spec['regex']) && preg_match($spec['regex'], $corpo) !== 1) {
                    return $base + ['estado' => 'CONTRATO_ALTERADO'];
                }
                if (isset($spec['form_id'])) {
                    $forms = array_map(fn ($f) => $f->getAttribute('id'), iterator_to_array($doc->getElementsByTagName('form')));
                    if (! in_array($spec['form_id'], $forms, true)) {
                        return $base + ['estado' => 'CONTRATO_ALTERADO'];
                    }
                }
                $campos = [];
                foreach ((new \DOMXPath($doc))->query('//input[@name]|//select[@name]|//textarea[@name]') as $campo) {
                    $campos[] = $campo->getAttribute('name');
                    $rotulos = $spec['opcoes_rotulos'][$campo->getAttribute('name')] ?? [];
                    if ($rotulos !== []) {
                        $encontradas = [];
                        foreach ($campo->getElementsByTagName('option') as $opcao) {
                            if (trim($opcao->getAttribute('value')) !== '') {
                                $encontradas[] = trim($opcao->textContent);
                            }
                        }
                        if (array_diff($rotulos, $encontradas) !== []) {
                            return $base + ['estado' => 'CONTRATO_ALTERADO'];
                        }
                    }
                    $exigidas = $spec['opcoes'][$campo->getAttribute('name')] ?? [];
                    if ($exigidas !== []) {
                        $opcoes = [];
                        foreach ($campo->getElementsByTagName('option') as $opcao) {
                            $opcoes[] = $opcao->getAttribute('value');
                        }
                        if (array_diff($exigidas, $opcoes) !== []) {
                            return $base + ['estado' => 'CONTRATO_ALTERADO'];
                        }
                    }
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($anterior);
            }
        }

        return $base + ['estado' => array_diff($spec['campos'], $campos) === [] ? 'VIVO' : 'CONTRATO_ALTERADO'];
    }
}
