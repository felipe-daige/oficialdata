<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Scmpp\ProcessoParser;
use Illuminate\Support\Facades\Http;

/** SCMPP oficial do Projudi, MNI 2.2.2. Contrato: docs/provedores/tjpr-scmpp/README.md. */
class TjprScmppProvider implements ConsultaProvider
{
    public function __construct(private readonly ProcessoParser $parser = new ProcessoParser) {}

    public function nome(): string
    {
        return 'tjpr_scmpp';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $grau = match ($slug) {
            'scmpp/tjpr/primeiro-grau' => 1,
            'scmpp/tjpr/segundo-grau' => 2,
            default => null,
        };
        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? ''));
        if ($grau === null || strlen($numero) !== 20 || substr($numero, 13, 3) !== '816') {
            return new RespostaProvider('erro_participante', 0, [], 'Informe um número CNJ do TJPR.', billable: false, price: 0);
        }

        $config = (array) config('consultas.providers.tjpr_scmpp', []);
        $id = (string) ($config['id_consultante'] ?? '');
        $codigo = (string) ($config['codigo'] ?? '');
        $endpoint = (string) ($config['endpoints'][$grau] ?? '');
        if (! ($config['habilitado'] ?? false) || $id === '' || $codigo === '' || $endpoint === '') {
            return $this->indisponivel('A integração SCMPP do TJPR ainda não está habilitada. Consulte o portal público oficial.');
        }

        // A documentação descritiva diz Manifestante, mas o WSDL vigente exige Consultante.
        // A data diária é a do tribunal, não o UTC usado na persistência do Laravel.
        $senha = md5($codigo.now('America/Sao_Paulo')->format('Ymd'));
        $campos = [
            'idConsultante' => $id,
            'senhaConsultante' => $senha,
            'numeroProcesso' => $numero,
            'movimentos' => 'true',
            'incluirCabecalho' => 'true',
            // Sem download automático de todas as peças binárias. A consulta traz metadados e
            // movimentações; documento sigiloso não é produto da consulta pública.
            'incluirDocumentos' => 'false',
        ];
        $xml = new \DOMDocument('1.0', 'UTF-8');
        $envelope = $xml->createElementNS('http://schemas.xmlsoap.org/soap/envelope/', 'soap:Envelope');
        $xml->appendChild($envelope);
        $body = $envelope->appendChild($xml->createElementNS('http://schemas.xmlsoap.org/soap/envelope/', 'soap:Body'));
        $consulta = $body->appendChild($xml->createElementNS('http://www.cnj.jus.br/servico-intercomunicacao-2.2.2/', 'mni:consultarProcesso'));
        foreach ($campos as $nome => $valor) {
            $elemento = $xml->createElementNS('http://www.cnj.jus.br/tipos-servico-intercomunicacao-2.2.2', 'tip:'.$nome);
            $elemento->appendChild($xml->createTextNode($valor));
            $consulta->appendChild($elemento);
        }

        try {
            $resposta = Http::timeout((int) ($config['timeout'] ?? 40))
                ->withOptions(['allow_redirects' => false])
                ->withHeaders(['SOAPAction' => '"http://www.cnj.jus.br/servico-intercomunicacao-2.2.2/consultarProcesso"'])
                ->withBody($xml->saveXML(), 'text/xml; charset=UTF-8')->post($endpoint);
        } catch (\Throwable) {
            // Não registrar exceção de transporte: pode conter o envelope com credenciais.
            return $this->indisponivel('O SCMPP do TJPR não respondeu. Consulte o portal público oficial.');
        }

        if (! $resposta->successful()) {
            return $this->indisponivel('O SCMPP do TJPR está indisponível. Consulte o portal público oficial.');
        }

        $processo = $this->parser->parse($resposta->body(), $numero);
        if ($processo === null) {
            // Fault, sucesso=false, sigilo e XML desconhecido não provam ausência. Não devolver
            // mensagem SOAP bruta (a origem pode ecoar dados da autenticação).
            return $this->indisponivel('O SCMPP não forneceu uma ficha pública válida para este número.');
        }

        return new RespostaProvider('sucesso', 200, ['data' => [[
            'processos' => [$processo], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 1,
        ]]], billable: false, price: 0, origemRespondeu: true);
    }

    private function indisponivel(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: 0);
    }
}
