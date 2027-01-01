<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Dto\TjpaCertidaoConsultaV1;
use App\Services\Consultas\Dto\TjpaCertidaoResultadoV1;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjpaCivelFonte;
use App\Services\Tjpa\TjpaCertidaoService;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\Uf;
use Illuminate\Support\Str;
use RuntimeException;

class RpaTjpaCertidoesProvider implements ConsultaProvider
{
    /** Redação da negativa de CPF, medida no PDF real de 31/12/2026: a qualificação fica entre o nome e o CPF. */
    private const DECLARACAO_PF = '~\bNAO CONSTAM EM NOME DE\s*:?\s*(?<nome>[^:;,]{1,180}?)\s*,\s*BRASILEIR[OA](?:\(A\))?,'
        .'\s*FILH[OA](?:\(A\))? DE [^:;,]{1,380},\s*NASCID[OA](?:\(A\))? AOS (?<nascimento>\d{2}/\d{2}/\d{4}),'
        .'\s*NATURAL DE (?<natural>[^:;,]{1,40}?),\s*INSCRIT[OA](?:\(A\))? NO CPF SOB O N[O.]?\s*'
        .'(?<cpf>\d{3}\.\d{3}\.\d{3}-\d{2}|\d{11}),?\s*DISTRIBUICAO DE FEITOS CIVEIS\b~';

    public function __construct(private TjpaCertidaoService $certidoes) {}

    public function nome(): string
    {
        return 'rpa_tjpa_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $fonte = new CertidaoTjpaCivelFonte;
        if (! $fonte->pronta()) {
            return $this->indisponivel('FONTE_EM_MANUTENCAO', 'A certidão cível do TJPA está indisponível. Nada foi cobrado.', 602);
        }

        $pedido = TjpaCertidaoConsultaV1::doAlvo($params);
        if (! $pedido->completa()) {
            return $this->indisponivel('ENTRADA_INCOMPLETA', $fonte->motivoIndisponivel($params), 606);
        }

        try {
            $saida = $this->certidoes->emitir(
                documento: $pedido->documento,
                tipoPessoa: $pedido->pf() ? 'CPF' : 'CNPJ',
                razaoSocial: $pedido->pf() ? '' : $pedido->nome,
                natureza: $fonte::NATUREZA,
                tipoCertidao: $fonte::TITULO,
                nascimento: $pedido->nascimentoBr(),
                campos: $pedido->pf() ? ['nomePessoa' => $pedido->nome, 'nomeMae' => $pedido->nomeMae] : [],
                estadoCivil: $pedido->estadoCivilNoPortal(),
                nacionalidade: $pedido->nacionalidade,
                ufNascimento: $pedido->ufNascimento,
            );
        } catch (RuntimeException) {
            return $this->indisponivel();
        }

        if (($saida['estado'] ?? null) !== 'SUCESSO' || ($saida['http'] ?? 200) !== 200) {
            return $this->indisponivel();
        }

        $erro = $saida['bruto']['erro'] ?? null;
        if (in_array($erro, [1, 1.0], true)) {
            return $this->sucesso(new TjpaCertidaoResultadoV1(
                'Em andamento',
                false,
                true,
                5,
                'O TJPA informou processo encontrado e prazo de 5 dias úteis para análise. '
                    .'Para pedir a análise, protocole a solicitação na Central de Certidão do TJPA. '
                    .'A certidão ainda não foi emitida.',
            ));
        }

        if (! in_array($erro, [0, 0.0], true) || ! $this->pdfConfere($saida, $pedido)) {
            return $this->indisponivel();
        }

        return $this->sucesso(new TjpaCertidaoResultadoV1(
            'Negativa',
            true,
            false,
            null,
            null,
            is_scalar($saida['codigoValidacao'] ?? null) ? (string) $saida['codigoValidacao'] : null,
            $this->data($saida['dataEmissao'] ?? null),
            $this->data($saida['dataValidade'] ?? null),
            $saida['documentoBase64'],
        ));
    }

    private function pdfConfere(array $saida, TjpaCertidaoConsultaV1 $pedido): bool
    {
        $pdf = is_string($saida['documentoBase64'] ?? null) ? base64_decode($saida['documentoBase64'], true) : false;
        if ($pdf === false || ! str_starts_with($pdf, '%PDF-') || ! str_ends_with(rtrim($pdf), '%%EOF')
            || strlen($pdf) > ComprovanteArquivador::tamanhoMaximoDe(CertidaoTjpaCivelFonte::CHAVE)) {
            return false;
        }

        $tipoFinal = $saida['idTipoCertidaoFinal'] ?? null;
        if ($tipoFinal !== null && ! in_array($tipoFinal, [1, '1'], true)) {
            return false;
        }

        $textoPdf = $saida['textoPdf'] ?? null;
        if (! is_string($textoPdf)) {
            return false;
        }

        $titulo = str_replace(' ', '\s+', $this->texto(CertidaoTjpaCivelFonte::TITULO));
        // Translitera linha a linha para que o título continue separado do cabeçalho e do corpo.
        $linhas = preg_split('/\R/u', mb_substr($textoPdf, 0, 600)) ?: [];
        $cabecalho = implode("\n", array_map(fn (string $linha) => $this->texto($linha), $linhas));
        if (! str_contains($this->texto($cabecalho), 'TRIBUNAL DE JUSTICA DO ESTADO DO PARA')
            || ! preg_match('~^'.$titulo.'$~m', $cabecalho)) {
            return false;
        }

        // Nome e documento precisam identificar o sujeito da mesma declaração de nada consta.
        // Se a redação divergir, recuse o PDF.
        $texto = $this->texto(preg_replace('/\bn\h*[º°]/iu', 'no', $textoPdf) ?? $textoPdf);
        $rotulo = $pedido->pf() ? 'CPF' : 'CNPJ';
        $padraoDoc = $pedido->pf() ? '(?:\d{3}\.\d{3}\.\d{3}-\d{2}|\d{11})' : '(?:\d{2}\.\d{3}\.\d{3}/\d{4}-\d{2}|\d{14})';
        $declaracao = '~\b(?:NAO|NADA) CONSTAM?\b(?:(?!\bCONSTAM?\b)[^;:.]){0,240}?\bEM NOME DE\s*:?\s*'
            .'([^:;]{1,180}?),?\s+(?:INSCRIT[OA] N[OA]\s+)?'.$rotulo
            .'\s*(?:SOB\s+(?:O\s+)?)?(?:N(?:O|UMERO)?\.?\s*)?:?\s*('.$padraoDoc.')\b~u';

        if ($pedido->pf() && preg_match(self::DECLARACAO_PF, $texto, $pf)) {
            return $this->texto($pf['nome'], nome: true) === $this->texto($pedido->nome, nome: true)
                && Documento::normalizar($pf['cpf']) === $pedido->documento
                && $pf['nascimento'] === $pedido->nascimentoBr()
                && $this->texto($pf['natural'], nome: true) === $this->texto((string) Uf::nome($pedido->ufNascimento), nome: true);
        }

        if (! preg_match($declaracao, $texto, $achado)) {
            return false;
        }

        return $this->texto($achado[1], nome: true) === $this->texto($pedido->nome, nome: true)
            && Documento::normalizar($achado[2]) === $pedido->documento;
    }

    private function texto(string $valor, bool $nome = false): string
    {
        $valor = preg_replace('/\s+/u', ' ', $valor) ?? $valor;
        $ascii = strtoupper(Str::ascii($valor, 'pt'));

        return trim((string) preg_replace($nome ? '/[^A-Z0-9]+/' : '/\s+/', ' ', $ascii));
    }

    private function data(mixed $valor): ?string
    {
        if (! is_string($valor) || ! preg_match('~^(\d{2})/(\d{2})/(\d{4})$~D', $valor, $partes)
            || ! checkdate((int) $partes[2], (int) $partes[1], (int) $partes[3])) {
            return null;
        }

        return DataBr::parse($valor)?->toDateString();
    }

    private function sucesso(TjpaCertidaoResultadoV1 $resultado): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['resultado' => $resultado], $resultado->mensagem,
            billable: false, origemRespondeu: true);
    }

    private function indisponivel(
        string $codigo = 'TJPA_CERTIDAO_INDISPONIVEL',
        string $mensagem = 'O TJPA não entregou uma certidão cível válida para os dados consultados. Nada foi cobrado.',
        int $httpCode = 605,
    ): RespostaProvider {
        return new RespostaProvider('fatal', $httpCode, ['codigo' => $codigo, 'mensagem' => $mensagem], $mensagem,
            billable: false, price: 0.0, semRetentativa: true);
    }
}
