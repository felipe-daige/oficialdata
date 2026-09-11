<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteAtendimentoAssistido;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Support\CertidaoBadge;
use App\Support\Consultas\EmolumentoCrc;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Documento;

/**
 * **Busca do assento de óbito** na base nacional da CRC — atendimento ASSISTIDO.
 *
 * Responde *existe registro de óbito para esta pessoa, e em que cartório, livro e folha* — sem
 * emitir a certidão. É o par barato da `CertidaoObitoFonte`, no mesmo desenho que o ONR já usa:
 * a `pesquisa_previa_bens` ACHA o imóvel, a `registradores_certidao` EMITE o documento.
 *
 * 🔴 **Ela também tapa o buraco que a descontinuação abriu.** Com `obito` e `obito_parentescos`
 * (Direct Data) fora em 2026-09-02, o sistema ficou sem resposta barata para "esta pessoa morreu?".
 * Esta responde — e de uma base melhor: é o acervo dos próprios cartórios, não base revendida.
 * O preço é maior (R$ 8,00 contra R$ 1,00) porque o custo é real: R$ 5,00 de busca paga na origem.
 *
 * ⚠️ **Não substitui a certidão, e a tela precisa dizer isso.** O que sai daqui é a LOCALIZAÇÃO do
 * registro, não um documento com fé pública. Inventário, seguro e baixa de sócio pedem a certidão.
 *
 * ⚖️ Não depende de convênio com a CRC. A busca por nome na base é o que o convênio gateia para
 * acesso direto; aqui quem consulta é o operador, pela interface do portal, como qualquer cidadão.
 *
 * Etapa 1 no `AtendimentoAssistidoProvider`; etapa 2 pela trilha de e-mail já existente — o
 * operador devolve o resultado da busca com o print da tela do portal.
 */
class ObitoRegistroFonte extends FonteCertidaoInfoSimples implements FonteAtendimentoAssistido, FonteEntregaEmail, FontePrecoDinamico
{
    public const CHAVE = 'obito_registro';

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function provider(): string
    {
        return 'assistido';
    }

    public function slug(): string
    {
        return 'crc/busca-obito';
    }

    /** Óbito é ato do registro civil das pessoas naturais. Ver o docblock da irmã. */
    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    /**
     * Gate duplo, igual ao da certidão: sem operador na fila e sem conta PJ no portal, a busca
     * também não acontece. As duas sobem e descem juntas — `CRC_CERTIDAO_OBITO_HABILITADO` é o
     * gate do ACESSO ao portal, não de um produto só.
     */
    public function pronta(): bool
    {
        return $this->validadaParaPublico() && (bool) config('crc.habilitado', false);
    }

    /**
     * 🔴 **Não gateia por UF, ao contrário da certidão** — e a assimetria é o contrato da origem,
     * não descuido. A busca custa R$ 5,00 **plana no país inteiro** (`valor_busca_crc`, medido nas
     * 27 UFs em 2026-09-01); quem varia por estado é o emolumento, que só existe quando se EMITE.
     * Sem tabela para consultar, não há UF que deixe esta fonte indisponível.
     *
     * A UF continua sendo pedida como parâmetro (a busca é por estado), mas ela endereça a
     * consulta — não decide o preço.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return (float) config('crc.busca_reais', 0) > 0;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A busca de registro de óbito está temporariamente indisponível: o custo da busca na '
            .'origem não está configurado, e não vendemos repasse sem saber o custo.';
    }

    /**
     * 💰 Preço = busca + margem do tier, com o mesmo piso em reais da certidão. Mesma escada do
     * ONR (`MargemOnrResolver`), porque a natureza é a mesma: repasse com intermediação nossa.
     *
     * 🔴 Aqui o PISO é quem manda quase sempre, e é de propósito: 25% de R$ 5,00 são R$ 1,25, que
     * não pagam o operador abrindo o portal, buscando e devolvendo o resultado. Sem o piso, a
     * fonte barata seria a que dá prejuízo.
     */
    public function precoPara(array $alvo): ?float
    {
        return $this->precoComMargem(MargemOnrResolver::paraAlvo($alvo));
    }

    public function precoReferencia(): float
    {
        return $this->precoComMargem(MargemOnrResolver::PADRAO_PCT) ?? 0.0;
    }

    public function custoCreditos(): float
    {
        return $this->precoReferencia();
    }

    private function precoComMargem(float $margemPct): ?float
    {
        $busca = (float) config('crc.busca_reais', 0);
        if ($busca <= 0) {
            return null;
        }

        return round($busca + max($busca * ($margemPct / 100), (float) config('crc.margem_piso_reais', 0)), 2);
    }

    /** O que o operador precisa ver na fila. `uf` endereça a busca; `data_obito` estreita a janela. */
    public function params(array $alvo): array
    {
        return parent::params($alvo) + array_filter([
            'nome' => trim((string) ($alvo['nome'] ?? '')),
            'uf' => (string) EmolumentoCrc::normalizar((string) ($alvo['uf'] ?? '')),
            'municipio' => trim((string) ($alvo['municipio'] ?? '')),
            'data_obito' => trim((string) ($alvo['data_obito'] ?? '')),
            'nome_mae' => trim((string) ($alvo['nome_mae'] ?? '')),
        ], fn ($v) => $v !== '');
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
            'status_consulta' => 'EM_EMISSAO',
            'certidao_codigo' => null,
            'emissao_data' => null,
            // A localização do assento não vence — nem o fato, nem o endereço dele no livro.
            'data_validade' => null,
            'nada_consta' => null,
            'mensagem' => 'Busca do registro na fila do cartório de registro civil. Avisamos com o '
                .'resultado — e, se houver assento, com o cartório, livro e folha para pedir a certidão.',
        ];
    }

    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? ''));
        if ($doc === '') {
            return [];
        }

        return array_filter([
            'orgao' => 'crc_rcpn',
            'documento' => $doc,
            'protocolo' => (string) ($bloco['protocolo_interno'] ?? ''),
            'email_envio' => \App\Support\EmailPedidoCertidao::gerar(),
        ], fn ($v) => $v !== '');
    }

    /**
     * Prazo curto: a busca é uma consulta de tela, não um pedido em cartório. O que a alonga é
     * fila do operador e expediente, não a origem — por isso um terço do prazo da certidão.
     */
    public function prazoEmailDias(): int
    {
        return (int) config('crc.prazo_busca_dias', 5);
    }

    // ── O que a fila do operador mostra. Ver `FonteAtendimentoAssistido`.

    public function portalOperador(): string
    {
        return 'https://www.registrocivil.org.br/';
    }

    public function balcaoOperador(): string
    {
        return 'Cartório de Registro Civil · busca do assento de óbito';
    }

    /** @return list<string> */
    public function passosOperador(): array
    {
        return [
            'Fazer a busca do assento pelo nome e, quando houver, pela data do óbito e nome da mãe.',
            'Anotar cartório, livro e folha — é o que a certidão exige e o que esta consulta entrega.',
            'Registrar o protocolo/localizador aqui na fila.',
            'Entregar o resultado por aqui quando concluir.',
        ];
    }

    /**
     * ⚠️ Rótulos da ORIGEM, não os nossos — o operador procura o campo com o nome que o formulário
     * dela usa.
     *
     * @return array<string, string>
     */
    public function camposOperador(): array
    {
        return [
            'nome' => 'Nome do falecido',
            'data_obito' => 'Data do óbito',
            'nome_mae' => 'Nome da mãe',
            'municipio' => 'Município',
            'uf' => 'UF',
        ];
    }
}
