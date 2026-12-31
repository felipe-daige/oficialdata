<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Rfb\CertidoesFila;

/**
 * Certidão de Regularidade Fiscal de IMÓVEL RURAL (ITR), emitida direto na Receita por robô próprio,
 * R$ 0 de provedor. É o caminho direto da `nirf_imovel`, que hoje sai pela revenda.
 *
 * 🟢 **Não é robô novo.** É o quarto tipo da MESMA tela de certidões que a `cnd_federal_direta` e a
 * `cnd_obra` já usam: rota `#/home/cib`, `tipoContribuinte: 'ITR'`, `tipoContribuinteEnum: 'CIB'`, lidos
 * no bundle da origem em 22/12/2026 (`TIPOS.ITR` em `docker/rpa/ferramentas/rfb-certidoes.mjs`). Mesmo
 * captcha, mesma fila do atendente do CIB, mesmos desfechos.
 *
 * Por que existe (24/12/2026): o braço rural da Ficha do Imóvel entra no lançamento, e a certidão do ITR
 * é peça do "Posso comprar esta terra?" e da "A garantia rural está limpa?". A revenda cobra R$ 0,26 e a
 * AppConsultaAI R$ 0,95 pela mesma certidão que a Receita emite de graça.
 *
 * 🔴 **Um produto, dois caminhos**, como a `cnd_federal`: o lote vende `nirf_imovel` e o
 * `CaminhoDiretoResolver` troca a instância por esta quando ela está liberada e o atendente está vivo.
 * O preço é o do PRODUTO (`CONSULTA_CREDITOS_NIRF_IMOVEL`, a mesma env da vendida), não o custo do caminho.
 *
 * 🔴 **A ENTRADA é o imóvel, não o consulente.** O número do imóvel na Receita tem 8 caracteres: o
 * antigo NIRF e o atual CIB rural são o mesmo número (`2.516.372-8`). Sem ele a fonte não chama e não cobra.
 *
 * ⚠️ **CONSULTAR É EMITIR**, como nas outras três: sem certidão válida no período, a origem emite uma
 * nova, documento real com código de autenticidade.
 *
 * 🔴 **Sem PDF não há veredito.** Captcha recusado, cadência ou timeout devolvem `retry` e estornam;
 * `SemDireitoCertidao` (o `620` da revenda: dados insuficientes) é INDETERMINADO. Nenhum deles é
 * "o imóvel deve ITR".
 */
class NirfImovelDiretaFonte implements Fonte, FonteDocumentoVigente
{
    public function __construct(private ?CertidoesFila $fila = null) {}

    private function fila(): CertidoesFila
    {
        return $this->fila ??= app(CertidoesFila::class);
    }

    /** Mesmo teto da CND Federal: é o mesmo captcha. */
    private function teto(): int
    {
        return (int) config('rpa.cnd_federal.teto_tentativas', 6);
    }

    public function chave(): string
    {
        return 'nirf_imovel_direta';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'rfb_certidoes';
    }

    public function slug(): string
    {
        return 'receita-federal/certidoes';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        return [
            // 🔴 O `ni` da chamada é o número do IMÓVEL, não o documento de quem consulta.
            'ni' => $this->numeroImovel($alvo),
            'tipo' => 'ITR',
            'teto' => $this->teto(),
        ];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /** Preço do PRODUTO vendido (`nirf_imovel`, mesma env): o cliente compra a certidão, não o caminho. */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.nirf_imovel_direta', 1.00);
    }

    /**
     * Liberação de produto e o atendente das certidões VIVO. Sem a chave em
     * `advocacia.fontes_publicas_liberadas` a troca não acontece e a `nirf_imovel` segue na revenda:
     * a liberação vem depois da prova com certidão real (`consulta:smoke-fonte`).
     */
    public function pronta(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        ) && $this->fila()->atendenteVivo();
    }

    /** Aplicável só com o número do imóvel no formato da origem: 8 letras ou dígitos. */
    public function aplicavelPara(array $alvo): bool
    {
        return preg_match('/^[A-Z0-9]{8}$/', $this->numeroImovel($alvo)) === 1;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->numeroImovel($alvo) === '') {
            return 'A certidão de imóvel rural exige o NIRF ou o CIB do imóvel.';
        }

        return 'O NIRF ou CIB informado não tem 8 caracteres. Confira o número: a Receita recusaria a consulta.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            return $this->bloco([
                'status' => $this->veredito($raw),
                'nirf' => $this->texto($raw, 'cib'),
                'titular' => $this->texto($raw, 'nome'),
                'certidao_codigo' => $this->texto($raw, 'certidao_codigo'),
                'emitida_em' => $this->texto($raw, 'emissao_data'),
                'valida_ate' => $this->texto($raw, 'data_validade'),
                'situacao' => $this->texto($raw, 'situacao'),
                'mensagem' => $this->texto($raw, 'mensagem'),
                // `segunda-via` = a certidão já existia · `emissao` = criamos uma nova na Receita.
                'via' => $this->texto($raw, 'via'),
                'tentativas_captcha' => isset($raw['tentativas']) ? (int) $raw['tentativas'] : null,
                // Lido e APAGADO pelo job depois de arquivar o PDF: nunca chega ao banco.
                'comprovante_bytes_base64' => $raw['pdf'] ?? null,
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'indeterminado') {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'mensagem' => $this->texto($raw, 'mensagem')
                    ?? 'A Receita Federal não conseguiu emitir a certidão deste imóvel rural pela Internet.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        // Número recusado pela origem (`NaoCadastrado`): o card precisa DIZER isso, senão a fonte some.
        if ($status === 'erro_participante') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $this->texto($raw, 'mensagem')
                    ?? 'A Receita Federal recusou o número do imóvel rural informado.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        // `retry` produz bloco e continua `retry`: o bloco faz o card aparecer, o status estorna.
        if ($status === 'retry') {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'mensagem' => $this->texto($raw, 'mensagem')
                    ?? 'A emissão direta na Receita não concluiu desta vez. Nada foi cobrado, tente novamente em alguns minutos.',
                'tentativas_captcha' => isset($raw['_tentativas']) ? (int) $raw['_tentativas'] : null,
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    /** Mesma regra da CND Federal: sem documento não há veredito; com ele, o tipo vai como a origem declarou. */
    private function veredito(array $raw): string
    {
        $temDocumento = filled($raw['pdf'] ?? null) || filled($raw['certidao_codigo'] ?? null);
        if (! $temDocumento) {
            return 'INDETERMINADO';
        }
        if (filled($raw['pdf'] ?? null) && blank($raw['tipo'] ?? null) && blank($raw['certidao_codigo'] ?? null)) {
            return 'INDETERMINADO';
        }

        return $this->texto($raw, 'tipo') ?? 'Negativa';
    }

    private function texto(array $raw, string $chave): ?string
    {
        $valor = trim((string) ($raw[$chave] ?? ''));

        return $valor !== '' ? $valor : null;
    }

    /** NIRF tem precedência, como na `nirf_imovel`; os dois são o mesmo número de 8 caracteres. */
    private function numeroImovel(array $alvo): string
    {
        $nirf = (string) ($alvo['nirf'] ?? '');

        return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $nirf !== '' ? $nirf : (string) ($alvo['cib'] ?? '')));
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
