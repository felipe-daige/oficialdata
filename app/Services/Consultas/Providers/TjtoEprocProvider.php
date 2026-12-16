<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\TjtoFichaParser;
use App\Services\Consultas\Eproc\TjtoTransporte;

/** TJTO tem consulta pública própria com gov.br; o envelope continua o da família eproc. */
class TjtoEprocProvider implements ConsultaProvider
{
    public function __construct(private TjtoTransporte $transporte, private TjtoFichaParser $parser, private TwoCaptcha $captcha) {}

    public function nome(): string
    {
        return 'eproc';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $grau = $slug === 'eproc/tjto/primeiro-grau' ? 1 : ($slug === 'eproc/tjto/segundo-grau' ? 2 : 0);
        $caderno = $grau === 1 ? 'primeiro-grau' : 'segundo-grau';
        if (! $grau || ! config('consultas.providers.eproc.portais.tjto.'.$caderno.'.habilitado', false) || ! $this->transporte->disponivel($grau)) {
            return $this->falha('A sessão pública do TJTO não está disponível.');
        }
        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? ''));
        if ($numero !== '') {
            if (strlen($numero) !== 20) {
                return $this->falha('Número de processo inválido.');
            }
            if (! $this->transporte->garantirSessao($grau)) {
                return $this->falha('A sessão pública do TJTO não voltou a tempo.');
            }
            $p = $this->ficha($grau, $numero);

            return $p ? $this->sucesso([$p]) : $this->falha('O TJTO não serviu a ficha pública; pode ser necessária a chave do processo.');
        }
        $pagina = max(1, min(10000, (int) ($params['pagina'] ?? 1)));
        $doc = (string) ($params['documento'] ?? '');
        if (! preg_match('/^(\d{11}|\d{14})$/', $doc)) {
            return $this->falha('Informe CPF/CNPJ válido.');
        }
        if (! $this->transporte->garantirSessao($grau)) {
            return $this->falha('A sessão pública do TJTO não voltou a tempo.');
        }
        $form = $this->transporte->requisitar($grau, 'PREPARAR');
        // A chave do reCAPTCHA é lida do iframe do próprio formulário, não fixada: em 16/11/2026 o
        // TJTO tinha trocado a única (`6LeU9DIp…`) por uma por grau, e a comparação literal recusava
        // os dois formulários antes do solver. A guarda que sobra é de formato e de origem.
        if (! isset($form['sitekey'], $form['url'])
            || ! preg_match('/^6L[\w-]{38}$/', (string) $form['sitekey'])
            || parse_url((string) $form['url'], PHP_URL_HOST) !== 'eproc'.$grau.'.tjto.jus.br') {
            return $this->falha('Formulário público do TJTO não reconhecido.');
        }
        $token = $this->captcha->resolverRecaptchaV2($form['sitekey'], $form['url'], tetoSegundos: 180);
        if (! $token) {
            return $this->falha('O desafio público do TJTO não foi resolvido.');
        }
        $r = $this->transporte->requisitar($grau, 'BUSCAR', ['documento' => $doc, 'token' => $token, 'pagina' => $pagina, 'sessao' => $form['sessao'] ?? '']);
        $d = json_decode($r['corpo'] ?? '', true);
        if (($r['http'] ?? 0) !== 200 || ! is_array($d) || ! isset($d['recordsTotal'], $d['recordsFiltered'], $d['data']) || ! is_array($d['data'])) {
            return $this->falha('Resposta pública do TJTO não reconhecida.');
        }
        $processos = [];
        foreach ($d['data'] as $linha) {
            if (! empty($linha['ValidacaoSessaoRequisicao']) || ! preg_match('/^\d{20}$/', $linha['NumProcesso'] ?? '')) {
                return $this->falha('Sessão ou relação pública do TJTO não reconhecida.');
            }
            $n = $linha['NumProcesso'];
            $processos[] = ['processo' => preg_replace('/^(\d{7})(\d{2})(\d{4})(\d)(\d{2})(\d{4})$/', '$1-$2.$3.$4.$5.$6', $n), 'autor' => trim(strip_tags(str_replace('<br>', '; ', $linha['NomeAutores'] ?? ''))), 'reu' => trim(strip_tags(str_replace('<br>', '; ', $linha['NomeReus'] ?? ''))), 'partes_rotulos' => ['autor', 'reu'], 'ficha_url' => 'https://eproc'.$grau.'.tjto.jus.br/consulta_publica/'.$grau.'G/processo/'.$n, 'janela_movimentacoes' => 'Relação por parte; eventos ainda não capturados.'];
        }
        if ((int) $d['recordsFiltered'] > 0 && ! $processos) {
            return $this->falha('O TJTO declarou registros sem servir a página.');
        }
        // Completar uma ficha limita o custo/latência; demais números são monitoráveis depois.
        if ($processos && ($ficha = $this->ficha($grau, $d['data'][0]['NumProcesso']))) {
            $processos[0] = $ficha + $processos[0];
        }

        return $this->sucesso($processos, (int) $d['recordsFiltered'], 0.015, $pagina);
    }

    private function ficha(int $grau, string $numero): ?array
    {
        $r = $this->transporte->requisitar($grau, 'FICHA', ['processo' => $numero]);

        return isset($r['informacoes_adicionais'], $r['partes'], $r['eventos']) ? $this->parser->ficha($r['informacoes_adicionais'], $r['partes'], $r['eventos']) : null;
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 503, [], $mensagem, false, 0.0);
    }

    private function sucesso(array $processos, ?int $total = null, float $custo = 0.0, int $pagina = 1): RespostaProvider
    {
        return new RespostaProvider($processos ? 'sucesso' : 'nao_encontrado', 200, ['data' => [['processos' => $processos, 'total_encontrado' => $total ?? count($processos), 'pagina_atual' => $pagina, 'paginas' => max(1, (int) ceil(($total ?? count($processos)) / 100)), 'fichas_truncadas' => max(0, count($processos) - 1), 'total_resultados' => $total ?? count($processos), 'consulta_truncada' => ($total ?? count($processos)) > count($processos)]]], billable: false, price: $custo, origemRespondeu: true);
    }
}
