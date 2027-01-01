<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Services\Consultas\Contracts\FonteConferenciaEmSegundos;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FonteVendaBloqueada;
use App\Services\Rpa\SessaoEprocGovbr;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\EmailPedidoCertidao;
use App\Support\Uf;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

final class TjscCivelEprocFonte extends EprocCertidaoDiretaFonteBase implements FonteConferenciaEmSegundos, FonteNaoIdempotente, FonteVendaBloqueada
{
    public const CHAVES = [1 => 'certidao_tjsc_civel_1g', 2 => 'certidao_tjsc_civel_2g'];

    public function __construct(private readonly int $grau)
    {
        if (! isset(self::CHAVES[$grau])) {
            throw new \InvalidArgumentException('Grau inválido para o TJSC.');
        }
    }

    public function chave(): string
    {
        return self::CHAVES[$this->grau];
    }

    protected function tribunal(): string
    {
        return 'tjsc';
    }

    protected function instanciaEsperada(): string
    {
        return $this->grau === 1 ? 'Primeiro Grau' : 'Segundo Grau';
    }

    protected function natureza(): string
    {
        return '/^(?:AÇÕES\s+)?C[ÍI]VE(?:L|IS)(?: EM GERAL)?(?: \(eproc\))?$/iu';
    }

    public static function liberada(): bool
    {
        return config('advocacia.tjsc_eproc.fonte', false) && config('advocacia.tjsc_eproc.protocolo', false);
    }

    public function pronta(): bool
    {
        return self::liberada() && filled(config('consultas.providers.eproc_certidoes.portais.tjsc'));
    }

    public function protocoloPronto(): bool
    {
        return $this->pronta() && SessaoEprocGovbr::viva('tjsc');
    }

    public function motivoVendaBloqueada(array $alvo): ?string
    {
        if (! $this->protocoloPronto()) {
            return 'O TJSC está indisponível para novos pedidos. Tente mais tarde.';
        }

        if (! filter_var(config('advocacia.email_solicitante'), FILTER_VALIDATE_EMAIL)
            || ! Documento::valido($this->documentoDe($alvo))
            || $this->nomeDe($alvo) === '' || $this->texto($alvo['finalidade'] ?? null) === '') {
            return 'Para pedir ao TJSC, informe nome, CPF ou CNPJ e finalidade da certidão. É necessário e-mail de contato configurado.';
        }

        if (mb_strlen($this->nomeDe($alvo)) > 250 || mb_strlen($this->texto($alvo['finalidade'])) > 800) {
            return 'Confira o tamanho do nome e da finalidade informados ao TJSC.';
        }

        if (Documento::ehCpf($this->documentoDe($alvo))) {
            if (! $this->filiacaoInformada($alvo)) {
                return 'O TJSC exige o nome da mãe e o nome do pai.';
            }
            foreach (['rg', 'nacionalidade', 'estado_civil', 'birthdate', 'data_nascimento', 'nascimento'] as $campo) {
                if (filled($alvo[$campo] ?? null) && $this->texto($alvo[$campo]) === '') {
                    return 'Confira os dados pessoais informados ao TJSC.';
                }
            }
            if (filled($alvo['rg'] ?? null) !== filled($alvo['orgao_expedidor'] ?? null)
                || (filled($alvo['rg'] ?? null) && preg_match('/^0+$/', $this->texto($alvo['rg'])))) {
                return 'Informe o RG junto com o órgão expedidor.';
            }
            $data = $this->nascimento($alvo);
            if ($data !== '' && ! $this->dataValida($data)) {
                return 'Confira a data de nascimento.';
            }
        }

        $endereco = $this->endereco($alvo);
        if ($endereco === []) {
            return 'Informe UF, município e endereço completo do consultado em até 290 caracteres.';
        }
        if (! Uf::valida($endereco['uf']) || blank($endereco['municipio'])) {
            return 'Informe a UF e o município do endereço do consultado.';
        }

        return null;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->motivoVendaBloqueada($alvo) === null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->motivoVendaBloqueada($alvo) ?? 'Confira os dados do pedido ao TJSC.';
    }

    public function motivoSemReteste(): string
    {
        return 'Não repetimos o envio. Confira o protocolo com o atendimento antes de solicitar de novo ao TJSC.';
    }

    private function filiacaoInformada(array $alvo): bool
    {
        foreach (['nome_mae', 'nome_pai'] as $campo) {
            $nome = Str::lower(Str::ascii($this->texto($alvo[$campo] ?? null)));
            if (mb_strlen($nome) > 250 || ! preg_match('/[a-z]{2}/', $nome)
                || in_array($nome, ['desconhecido', 'desconhecida', 'nao informado', 'nao informada', 'ignorado', 'ignorada', 'nao consta', 'nao sei'], true)) {
                return false;
            }
        }

        return true;
    }

    private function dataValida(string $valor): bool
    {
        $data = DataBr::parse($valor);

        return $data !== null && $data->isPast()
            && in_array($valor, [$data->format('d/m/Y'), $data->format('Y-m-d')], true);
    }

    private function nascimento(array $alvo): string
    {
        foreach (['birthdate', 'data_nascimento', 'nascimento'] as $campo) {
            if (filled($alvo[$campo] ?? null)) {
                return $this->texto($alvo[$campo]);
            }
        }

        return '';
    }

    /** A UF da consulta pode ser a do imóvel. O Kit informa a UF do vendedor em separado. */
    private function endereco(array $alvo): array
    {
        $pf = Documento::ehCpf($this->documentoDe($alvo));
        $uf = Uf::normalizar($alvo['uf_endereco'] ?? $alvo['uf_sede'] ?? $alvo['uf'] ?? '');
        $municipio = $this->texto($alvo['municipio_sede'] ?? $alvo['municipio'] ?? null);
        $rua = '';
        foreach (['outros_dados_endereco', 'endereco_sede', 'endereco'] as $campo) {
            if (filled($alvo[$campo] ?? null)) {
                $rua = $this->texto($alvo[$campo]);
                if ($rua === '') {
                    return [];
                }
                break;
            }
        }
        $enderecoParcial = filled($alvo['logradouro'] ?? null) || filled($alvo['cep'] ?? null);
        if (mb_strlen($rua) > 290 || ($rua === '' && (! $pf || $enderecoParcial))) {
            return [];
        }

        return compact('uf', 'municipio', 'rua');
    }

    public function params(array $alvo): array
    {
        $motivo = $this->motivoVendaBloqueada($alvo);
        if ($motivo !== null) {
            throw new \InvalidArgumentException($motivo);
        }

        $doc = $this->documentoDe($alvo);
        $pf = Documento::ehCpf($doc);
        $endereco = $this->endereco($alvo);
        $params = [
            'instancia[]' => (string) $this->grau,
            'modelo[]' => '1',
            'certidao_terceiros' => 'true',
            'tipo_pessoa' => $pf ? '1' : '2',
            'tipo_pessoa_hidden' => $pf ? '1' : '2',
            'nome' => $this->nomeDe($alvo),
            ($pf ? 'cpf' : 'cnpj') => $pf ? $doc : substr($doc, 0, 8),
            'email' => EmailPedidoCertidao::gerar(),
            'telefone' => $this->texto($alvo['telefone_solicitante'] ?? null),
            'finalidade' => $this->texto($alvo['finalidade']),
            'pais_endereco' => '1',
            // O robô troca os rótulos pelas opções do formulário e do GET /municipios/{idEstado}.
            'estado_endereco' => mb_strtoupper(Uf::nome($endereco['uf'])),
            'municipio_endereco' => $endereco['municipio'],
            'firstLoad' => '1',
            'declaracaoVeracidadeDados' => 'on',
            'declaracaoLGPD' => 'on',
            'enviar' => 'Enviar',
        ];
        if ($endereco['rua'] === '') {
            $params['endereco_nao_tem'] = '1';
        } else {
            $params['outros_dados_endereco'] = $endereco['rua'];
        }
        if (! $pf) {
            return $params;
        }

        $params['nome_mae'] = $this->texto($alvo['nome_mae']);
        $params['nome_pai'] = $this->texto($alvo['nome_pai']);
        $nascimento = $this->nascimento($alvo);
        foreach ([
            'rg' => $this->texto($alvo['rg'] ?? null),
            'nacionalidade' => $this->texto($alvo['nacionalidade'] ?? null),
            'estado_civil' => $this->texto($alvo['estado_civil'] ?? null),
            'data_nascimento' => $nascimento === '' ? '' : DataBr::parse($nascimento)->format('d/m/Y'),
        ] as $campo => $valor) {
            if ($valor === '') {
                $params[$campo.'_nao_tem'] = '1';
            } else {
                $params[$campo] = $valor;
            }
        }
        if (isset($params['rg'])) {
            $params['orgao_expedidor'] = $this->texto($alvo['orgao_expedidor']);
        }

        return $params;
    }

    public function extrairCorrelacao(array $data): array
    {
        $pedido = parent::extrairCorrelacao($data);

        return $pedido === [] ? [] : $pedido + ['nome_pedido' => $data['nome_pedido'] ?? null];
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        $params = parent::paramsObter($alvo, $correlacao);
        if (isset($params['cnpj'])) {
            $params['cnpj'] = substr($params['cnpj'], 0, 8);
        }

        return $params + ['nome_pedido' => $correlacao['nome_pedido'] ?? ''];
    }

    public function mapearObter(array $data): array
    {
        $pdf = base64_decode((string) ($data['comprovante_bytes_base64'] ?? ''), true);
        if (! is_string($pdf) || ! str_starts_with($pdf, '%PDF')) {
            return ['pronta' => false, 'bloco' => []];
        }

        $resultado = parent::mapearObter($data);
        if (($resultado['bloco']['nada_consta'] ?? null) === null) {
            // Um PDF divergente não pode entrar na pasta nem dar o bloco por entregue.
            $resultado['bloco']['comprovante_bytes_base64'] = null;
        }

        return $resultado;
    }

    private function mesmoDocumento(array $data): bool
    {
        $esperado = Documento::normalizar($data['documento_consultado'] ?? '');
        $impresso = Documento::normalizar($data['documento_certidao'] ?? '');

        return in_array(strlen($esperado), [8, 11, 14], true)
            && ($esperado === $impresso || (strlen($esperado) === 14 && substr($esperado, 0, 8) === $impresso));
    }

    protected function divergencia(array $data): ?string
    {
        $nome = Str::upper(Str::squish((string) ($data['nome_certidao'] ?? '')));
        if ($nome === '' || $nome !== Str::upper(Str::squish((string) ($data['nome_pedido'] ?? '')))
            || ! is_bool($data['nada_consta'] ?? null)
            || ($data['documento_confere'] ?? null) !== true
            || ! $this->mesmoDocumento($data)
            || ! str_contains((string) ($data['instancia'] ?? ''), $this->instanciaEsperada())
            || str_contains((string) $data['instancia'], $this->grau === 1 ? 'Segundo Grau' : 'Primeiro Grau')
            || ! preg_match($this->natureza(), (string) ($data['registros'] ?? ''))) {
            return 'O PDF do TJSC não confirmou os dados do pedido.';
        }

        return null;
    }

    public function mensagemAguardando(CarbonInterface $proxima, CarbonInterface $solicitado): string
    {
        $prazo = $this->limiteConferenciaEm($solicitado)->setTimezone('America/Sao_Paulo');

        return 'Aguardando o TJSC. Prazo previsto até '.$prazo->format('d/m').' (5 dias úteis).';
    }

    public function intervaloVerificacaoSegundos(): int
    {
        return 3600;
    }

    /** O dia do protocolo não entra na contagem. Inclui a conferência no fim do quinto dia útil. */
    public function limiteConferenciaEm(CarbonInterface $protocolado): CarbonInterface
    {
        $expediente = ExpedienteCartorio::de($this->expedienteConferencia());
        $amanha = $protocolado->copy()->setTimezone('America/Sao_Paulo')->addDay()->startOfDay();

        return $expediente->somarMinutosUteis($amanha, 5 * $expediente->minutosPorDiaUtil());
    }
}
