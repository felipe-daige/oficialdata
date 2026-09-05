<?php

namespace App\Services\Patrimonio;

use App\Models\BemEncontrado;
use App\Services\Investigacao\AlvosDoCadastro;
use App\Support\Bem;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;

/**
 * Quem a base de veículos aponta como dono/possuidor da placa — e se ele já é gente do usuário.
 *
 * 🔴 **Existe porque o `proprietario_documento` da `confirmacao_veicular` morria em `detalhes`.**
 * O Detran nomeia UMA pessoa por placa; até 2026-09-04 esse documento só era comparado com o
 * alvo da ficha ({@see PatrimonioService::deConfirmacaoVeicular()}) para decidir entre
 * `proprietario` e `ex_proprietario`. Quando não batia, o veredito era "ex" e ponto — inclusive
 * quando o dono de hoje era outro cliente do MESMO usuário, que é justamente o desenho que o
 * produto existe para achar. O cruzamento estava a uma chamada de distância
 * ({@see GrafoService::alvosPorDocumento()}) e ninguém entregava o documento a ela.
 *
 * ⚠️ **Derivado na leitura, nunca gravado.** Nada de carimbar o cruzamento em `detalhes`: o
 * cadastro do usuário muda — ele apaga um cliente, corrige um CPF —, e um selo congelado passaria
 * a afirmar um vínculo que o cadastro já desfez. Como efeito colateral, o cruzamento vale
 * RETROATIVO para todo veículo já no banco, sem reprocessar lote e sem pagar de novo.
 *
 * ⚠️ **Uma query por chamada, e a chamada é em LOTE.** O canvas roda com orçamento zero de rede e
 * ~16 queries num CNPJ com 2 sócios; uma consulta por veículo devolveria isso a dezenas.
 *
 * 🔴 O escopo é de CONTA. Placa de um cliente nunca acende no quadro de outro usuário.
 *
 * Spec: docs/superpowers/specs/2026-09-04-placa-cruzamento-e-associacao-design.md §2.1
 */
final class DonosDeVeiculo
{
    /** Quem consta como dono no cadastro de veículos daquela UF. */
    public const PAPEL_PROPRIETARIO = 'proprietario';

    /**
     * Quem está com o carro sem ser o dono — arrendamento, leasing, alienação fiduciária.
     * A origem publica os dois campos separados, e achatá-los num só apagaria a diferença que
     * decide se o bem é penhorável.
     */
    public const PAPEL_POSSUIDOR = 'possuidor';

    /** @var array<string, array{documento: string, nome: string, rotulo: string}> */
    private const PAPEIS = [
        self::PAPEL_PROPRIETARIO => [
            'documento' => 'proprietario_documento',
            'nome' => 'proprietario_nome',
            'rotulo' => 'Proprietário',
        ],
        self::PAPEL_POSSUIDOR => [
            'documento' => 'possuidor_documento',
            'nome' => 'possuidor_nome',
            'rotulo' => 'Possuidor',
        ],
    ];

    public function __construct(private readonly AlvosDoCadastro $cadastro) {}

    /**
     * @param  iterable<BemEncontrado>  $bens
     * @return array<int, list<array{papel: string, papel_rotulo: string, documento: string,
     *                               documento_formatado: string, nome: ?string, eh_o_alvo: bool,
     *                               alvo: ?array{tipo: string, id: int, nome: string, empresa_propria: bool, url: string}}>>
     */
    public function paraBens(int $userId, iterable $bens): array
    {
        $porBem = [];
        $docs = [];

        foreach ($bens as $bem) {
            if (! $bem instanceof BemEncontrado || $bem->tipo !== Bem::TIPO_VEICULO) {
                continue;
            }

            $detalhes = (array) ($bem->detalhes ?? []);
            $alvoDoc = Documento::normalizar((string) ($bem->alvo_documento ?? '')) ?? '';
            $linhas = [];

            foreach (self::PAPEIS as $papel => $campos) {
                $doc = Documento::normalizar((string) ($detalhes[$campos['documento']] ?? '')) ?? '';

                if ($doc === '') {
                    continue;
                }

                $linhas[] = [
                    'papel' => $papel,
                    'papel_rotulo' => $campos['rotulo'],
                    'documento' => $doc,
                    'documento_formatado' => $this->formatar($doc),
                    'nome' => $this->texto($detalhes[$campos['nome']] ?? null),
                    // O dono É o alvo: não é cruzamento, é a confirmação que o vínculo da linha
                    // já afirma. Repetir o nome do próprio alvo ao lado dele é ruído.
                    'eh_o_alvo' => $doc === $alvoDoc,
                    'alvo' => null,
                ];

                $docs[$doc] = true;
            }

            if ($linhas !== []) {
                $porBem[(int) $bem->id] = $linhas;
            }
        }

        if ($porBem === []) {
            return [];
        }

        $alvos = $this->cadastro->porDocumento($userId, array_keys($docs));

        foreach ($porBem as $bemId => $linhas) {
            foreach ($linhas as $i => $linha) {
                $alvo = $alvos[$linha['documento']] ?? null;

                if ($alvo === null) {
                    continue;
                }

                $porBem[$bemId][$i]['alvo'] = [
                    'tipo' => (string) $alvo['tipo'],
                    'id' => (int) $alvo['id'],
                    'nome' => (string) $alvo['nome'],
                    'empresa_propria' => (bool) ($alvo['empresa_propria'] ?? false),
                    'url' => route('app.bens.alvo', ['tipo' => $alvo['tipo'], 'id' => $alvo['id']]),
                ];
                // O nome do CADASTRO vence o da base: é como o usuário chama a pessoa, e a base
                // abrevia ("MARIA D"). Sem cadastro, fica o que a origem devolveu — nunca um nome
                // inventado a partir do documento.
                $porBem[$bemId][$i]['nome'] = (string) $alvo['nome'];
            }
        }

        return $porBem;
    }

    private function formatar(string $doc): string
    {
        return match (strlen($doc)) {
            11 => Cpf::formatar($doc),
            14 => Cnpj::formatar($doc),
            default => $doc,
        };
    }

    private function texto(mixed $valor): ?string
    {
        $valor = trim((string) ($valor ?? ''));

        return $valor === '' ? null : $valor;
    }
}
