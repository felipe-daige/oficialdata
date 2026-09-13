<?php

namespace App\Services\Consultas\ValoresReceber;

use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Support\HoraBr;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * A tela do Sistema de Valores a Receber (SVR) que o TITULAR salva e o usuário anexa ao resultado.
 *
 * 🔴 **Existe porque o dado não sai de outro jeito.** O `bcb/valores-receber` só diz SE existem
 * valores. Valor, instituição, origem e contato ficam no SVR logado, que o manual do BCB reserva ao
 * próprio titular — gov.br prata/ouro com duas etapas, CNPJ vinculado no caso da empresa — e cujo
 * login "veda, ainda, a solicitação de valores por terceiros" (sigilo bancário, LC 105/2001). O
 * mesmo manual diz que o titular pode "compartilhar/imprimir/salvar a tela": é essa peça que entra
 * aqui. Nenhuma senha nem código passa por nós, e a mensagem pronta diz isso ao titular com todas
 * as letras — o BCB avisa que não pede senha, e mensagem que pedisse pareceria golpe.
 *
 * O arquivo é um upload comum de Meus Arquivos (`arquivos/{user}/…`): conta na cota, aparece na
 * central e pode ser apagado lá. O resultado guarda só o ponteiro, em `svr_telas[]` do bloco do BCB.
 */
class TelaSvr
{
    public const FONTE = 'bcb_valores_receber';

    /** O titular pode mandar a tela da PF e a da empresa, ou a lista em mais de uma página. */
    public const MAX_TELAS = 5;

    public const MAX_MB = 10;

    /** @var list<string> */
    public const EXTENSOES = ['pdf', 'png', 'jpg', 'jpeg', 'webp'];

    public function __construct(private readonly ArquivoUsuarioService $arquivos) {}

    /** Só o achado tem o que buscar no SVR. */
    public static function aplicavel(array $dados): bool
    {
        return ($dados[self::FONTE]['possui_valores_receber'] ?? null) === true;
    }

    /**
     * Seção do card do BCB: o caminho, a mensagem ao titular e as telas já anexadas.
     *
     * @return array<string, mixed>|null
     */
    public function secao(ConsultaResultado $resultado): ?array
    {
        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];

        if (! self::aplicavel($dados) || $resultado->getKey() === null) {
            return null;
        }

        $telas = [];
        foreach (array_values((array) ($dados[self::FONTE]['svr_telas'] ?? [])) as $indice => $tela) {
            $arquivo = (string) ($tela['arquivo'] ?? '');

            $telas[] = [
                'nome' => (string) ($tela['nome_original'] ?? 'tela-svr'),
                'url' => route('app.consulta.svr-tela.baixar', [$resultado->getKey(), $indice]),
                'enviado_em' => HoraBr::de($tela['enviado_em'] ?? null),
                'enviado_por_nome' => $tela['enviado_por_nome'] ?? null,
                // Apagada em Meus Arquivos: o card diz isso em vez de oferecer link morto.
                'disponivel' => $arquivo !== '' && Storage::disk('local')->exists($arquivo),
            ];
        }

        return [
            'mensagem_cliente' => $this->mensagemCliente($dados),
            'upload_url' => route('app.consulta.svr-tela.enviar', $resultado->getKey()),
            'telas' => $telas,
            'pode_enviar' => count($telas) < self::MAX_TELAS,
            'max_telas' => self::MAX_TELAS,
            'max_mb' => self::MAX_MB,
            'aceita' => '.'.implode(',.', self::EXTENSOES),
        ];
    }

    /**
     * Grava o arquivo em Meus Arquivos e o ponteiro no resultado, sob lock da linha.
     *
     * @return array<string, mixed> a entrada gravada em `svr_telas[]`
     *
     * @throws ValidationException
     */
    public function anexar(ConsultaResultado $resultado, UploadedFile $arquivo, User $dono, User $ator): array
    {
        return DB::transaction(function () use ($resultado, $arquivo, $dono, $ator) {
            $linha = ConsultaResultado::query()->lockForUpdate()->findOrFail($resultado->getKey());
            $dados = is_array($linha->resultado_dados) ? $linha->resultado_dados : [];

            if (! self::aplicavel($dados)) {
                throw ValidationException::withMessages([
                    'arquivo' => 'A tela do SVR só se anexa a uma consulta em que o Banco Central apontou valores a receber.',
                ]);
            }

            $existentes = array_values((array) ($dados[self::FONTE]['svr_telas'] ?? []));

            if (count($existentes) >= self::MAX_TELAS) {
                throw ValidationException::withMessages([
                    'arquivo' => 'Esta consulta já tem '.self::MAX_TELAS.' telas do SVR anexadas.',
                ]);
            }

            // Cota, lock por usuário e limpeza em falha parcial são do serviço de Meus Arquivos.
            [$path] = $this->arquivos->armazenar($dono, [$arquivo]);

            $tela = [
                'arquivo' => $path,
                'nome_original' => $arquivo->getClientOriginalName(),
                'enviado_em' => now()->toIso8601String(),
                // O ATOR, não o dono: numa conta com equipe quem pergunta "de onde veio isto?" quer
                // saber quem anexou.
                'enviado_por' => $ator->id,
                'enviado_por_nome' => $ator->name,
            ];

            $dados[self::FONTE]['svr_telas'] = [...$existentes, $tela];
            $linha->resultado_dados = $dados;
            $linha->save();

            return $tela;
        });
    }

    /** Caminho da tela `$indice`, só se ela pertence ao usuário e ainda existe no disco. */
    public function caminho(ConsultaResultado $resultado, int $indice, int $userId): ?string
    {
        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
        $tela = array_values((array) ($dados[self::FONTE]['svr_telas'] ?? []))[$indice] ?? null;
        $path = is_array($tela) ? (string) ($tela['arquivo'] ?? '') : '';

        if ($path === '' || str_contains($path, '..') || ! str_starts_with($path, "arquivos/{$userId}/")) {
            return null;
        }

        return Storage::disk('local')->exists($path) ? $path : null;
    }

    /** @return array<string, mixed>|null */
    public function tela(ConsultaResultado $resultado, int $indice): ?array
    {
        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
        $tela = array_values((array) ($dados[self::FONTE]['svr_telas'] ?? []))[$indice] ?? null;

        return is_array($tela) ? $tela : null;
    }

    /**
     * Texto que o usuário cola no WhatsApp ou no e-mail do titular.
     *
     * 🔴 O endereço vai para ser DIGITADO, não como link: o BCB diz que não manda link e que o
     * único site é `valoresareceber.bcb.gov.br`, então a própria mensagem ensina o titular a
     * desconfiar de link — inclusive de um que parecesse vir de nós.
     */
    private function mensagemCliente(array $dados): string
    {
        $contexto = (array) ($dados['_alvo_contexto'] ?? []);
        $documento = preg_replace('/\D/', '', (string) ($contexto['documento'] ?? ''));
        $ehEmpresa = strtoupper((string) ($contexto['tipo_pessoa'] ?? '')) === 'PJ' || strlen($documento) === 14;

        if ($ehEmpresa) {
            return implode("\n", [
                'Olá! Na consulta ao Banco Central apareceu que a empresa tem valores a receber. Para saber quanto é e em qual banco:',
                '',
                '1. Digite no navegador valoresareceber.bcb.gov.br (é o único site oficial).',
                '2. Entre com a conta gov.br que tem o CNPJ vinculado (qualquer vínculo, exceto colaborador).',
                '3. Clique em "Meus valores a receber" e selecione a empresa.',
                '4. Salve a tela em PDF (no computador: Imprimir → Salvar como PDF) ou tire um print, e me envie.',
                '',
                'Você não precisa me passar senha nem código: só a tela.',
            ]);
        }

        $primeiroNome = trim(explode(' ', trim((string) ($contexto['nome'] ?? '')))[0] ?? '');
        $saudacao = $primeiroNome !== ''
            ? 'Olá, '.mb_convert_case(mb_strtolower($primeiroNome), MB_CASE_TITLE).'!'
            : 'Olá!';

        return implode("\n", [
            $saudacao.' Na consulta ao Banco Central apareceu que você tem valores a receber. Para saber quanto é e em qual banco:',
            '',
            '1. Digite no navegador valoresareceber.bcb.gov.br (é o único site oficial).',
            '2. Entre com a sua conta gov.br (nível prata ou ouro, com verificação em duas etapas).',
            '3. Clique em "Meus valores a receber".',
            '4. Salve a tela em PDF (no computador: Imprimir → Salvar como PDF) ou tire um print, e me envie.',
            '',
            'Você não precisa me passar senha nem código: só a tela.',
        ]);
    }
}
