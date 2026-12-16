<?php

namespace App\Services\Ficha;

use App\Models\User;
use App\Support\Reports\MarcaCliente;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Marca da imobiliária no PDF (15/12/2026; liberada para todos em 16/12/2026, com o PDF pago por quem não tem plano). O dono da conta envia a logo, o nome e
 * uma linha de contato em Plano e crédito; todo relatório pedido depois sai com a logo dela no topo, a
 * Ficha como quem conferiu e o contato no fim. Documento do cartório ou da prefeitura nunca leva marca.
 *
 * Mora em disco, um arquivo por conta (sem tabela nova): `ficha/marcas/{dono}.json` e a logo ao lado,
 * já refeita em PNG pequeno. Vale só com plano vigente: o plano que acaba leva a marca junto, e ela
 * volta se o plano voltar.
 */
class MarcaImobiliaria
{
    private const PASTA = 'ficha/marcas';

    public function __construct(private AssinaturaFicha $assinaturas) {}

    /** O plano da conta permite a marca. */
    public function liberada(User $user): bool
    {
        return (bool) $this->assinaturas->assinatura($user)?->vigente();
    }

    /** @return array{nome: string, contato: ?string, logo: ?string, versao: string}|null */
    public function da(User $user): ?array
    {
        $arquivo = self::PASTA.'/'.$user->accountOwner()->id.'.json';
        $dados = Storage::disk('local')->exists($arquivo) ? json_decode((string) Storage::disk('local')->get($arquivo), true) : null;

        return is_array($dados) && filled($dados['nome'] ?? null) ? $dados : null;
    }

    /**
     * Grava a marca. Sem logo nova, fica a que já estava.
     *
     * @param  array{nome: string, contato?: ?string}  $dados
     *
     * @throws RuntimeException mensagem pronta para a tela
     */
    public function salvar(User $user, array $dados, ?UploadedFile $logo): void
    {
        if (! $this->assinaturas->dono($user)) {
            throw new RuntimeException('Só o dono da conta muda a marca do PDF.');
        }
        $dono = $user->accountOwner()->id;
        $antes = $this->da($user);
        $caminho = $antes['logo'] ?? null;
        if ($logo !== null) {
            $png = MarcaCliente::png((string) file_get_contents($logo->getRealPath()));
            $caminho = self::PASTA.'/'.$dono.'-'.substr(hash('sha256', $png), 0, 16).'.png';
            Storage::disk('local')->put($caminho, $png);
            if (($antes['logo'] ?? null) !== null && $antes['logo'] !== $caminho) {
                Storage::disk('local')->delete($antes['logo']);
            }
        }
        $marca = ['nome' => trim($dados['nome']), 'contato' => trim((string) ($dados['contato'] ?? '')) ?: null, 'logo' => $caminho];
        // A versão muda com qualquer parte da marca: o PDF já gerado com ela (`PdfComMarca`) é refeito quando ela muda.
        $marca['versao'] = substr(hash('sha256', $marca['nome'].'|'.$marca['contato'].'|'.($caminho ?? '').'|'.now()->timestamp), 0, 8);
        Storage::disk('local')->put(self::PASTA.'/'.$dono.'.json', (string) json_encode($marca, JSON_UNESCAPED_UNICODE));
    }

    /** @throws RuntimeException */
    public function remover(User $user): void
    {
        if (! $this->assinaturas->dono($user)) {
            throw new RuntimeException('Só o dono da conta muda a marca do PDF.');
        }
        if (($logo = $this->da($user)['logo'] ?? null) !== null) {
            Storage::disk('local')->delete($logo);
        }
        Storage::disk('local')->delete(self::PASTA.'/'.$user->accountOwner()->id.'.json');
    }

    /** O PNG da logo, para a prévia da tela; null sem logo. */
    public function logo(User $user): ?string
    {
        $logo = $this->da($user)['logo'] ?? null;

        return $logo !== null && Storage::disk('local')->exists($logo) ? (string) Storage::disk('local')->get($logo) : null;
    }

    /**
     * O que vai no pedido à OficialData (`marca_cliente`); null sem plano ou sem marca.
     *
     * @return array{nome: string, contato: ?string, logo: ?string}|null logo em base64
     */
    public function paraApi(User $user): ?array
    {
        return $this->liberada($user) ? $this->paraPdf($user) : null;
    }

    /**
     * A marca salva, no formato da OficialData, com ou sem plano: "Gerar com a minha marca" (16/12/2026) é liberado para
     * todos e cobra de quem não tem plano (`PdfComMarca`).
     *
     * @return array{nome: string, contato: ?string, logo: ?string}|null logo em base64
     */
    public function paraPdf(User $user): ?array
    {
        $marca = $this->da($user);
        if ($marca === null) {
            return null;
        }
        $logo = $marca['logo'] !== null && Storage::disk('local')->exists($marca['logo']) ? base64_encode((string) Storage::disk('local')->get($marca['logo'])) : null;

        return ['nome' => $marca['nome'], 'contato' => $marca['contato'], 'logo' => $logo];
    }
}
