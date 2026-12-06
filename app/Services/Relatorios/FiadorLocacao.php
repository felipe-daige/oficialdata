<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Documento;

/**
 * Fiador opcional do R4 (docs/produtos/relatorios/r4-inquilino.md, seção "Fiador"): UM fiador, PF
 * ou PJ, com UM imóvel informado por matrícula. Aqui mora o que recusa ANTES de cobrar: portão,
 * documento, nome, matrícula, cotação do cartório e venda bloqueada da matrícula.
 *
 * Portão `relatorios.inquilino.fiador.liberado_para`: `admin` no lançamento; `todos` abre a tela,
 * a API e o "Posso alugar?" da Ficha (que não têm admin do outro lado).
 */
class FiadorLocacao
{
    public const PORTAO = 'O relatório com fiador ainda não está à venda.';

    public const INDISPONIVEL = 'A matrícula do cartório está fora do ar agora. Peça o relatório sem fiador ou tente de novo mais tarde.';

    public function __construct(private PedidoRelatorioImovel $imovel, private FonteRegistry $registry) {}

    /** Aberto a todos: o que a API e a Ficha perguntam. */
    public static function habilitado(): bool
    {
        return config('relatorios.inquilino.fiador.liberado_para', 'admin') === 'todos';
    }

    /**
     * Admin e a conta interna da Ficha (`api.relatorios.isentas`) testam antes do público: a Ficha
     * vende pela API e tem portão próprio na vitrine.
     */
    public static function liberadoPara(?User $ator): bool
    {
        if (self::habilitado() || (bool) $ator?->is_admin) {
            return true;
        }
        $isentas = (array) config('api.relatorios.isentas', []);

        return $ator !== null && $isentas !== [] && in_array((int) $ator->accountOwner()->ownedAccount?->id, $isentas, true);
    }

    /**
     * @param  array<string, mixed>  $entrada  documento, nome, nascimento?, imovel{matricula, cartorio, municipio, uf}
     * @return array{documento: string, tipo_pessoa: string, nome: string, nascimento: ?string, imovel: array{matricula: string, cartorio: string, municipio: string, uf: string}}|null
     *
     * @throws \RuntimeException mensagem pronta para a tela
     */
    public function normalizar(array $entrada, string $documentoInquilino, ?User $ator): ?array
    {
        $doc = Documento::normalizar((string) ($entrada['documento'] ?? ''));
        if ($doc === '') {
            return null;
        }
        if (! self::liberadoPara($ator)) {
            throw new \RuntimeException(self::PORTAO);
        }
        if (! in_array(strlen($doc), [11, 14], true) || ! Documento::valido($doc)) {
            throw new \RuntimeException('CPF/CNPJ do fiador inválido.');
        }
        if ($doc === Documento::normalizar($documentoInquilino)) {
            throw new \RuntimeException('O fiador não pode ser o próprio inquilino.');
        }
        $nome = trim(preg_replace('/\s+/', ' ', (string) ($entrada['nome'] ?? '')) ?? '');
        if ($nome === '') {
            throw new \RuntimeException('Informe o nome do fiador.');
        }

        $bruto = (array) ($entrada['imovel'] ?? []);
        $imovel = [];
        foreach (['matricula' => 'o número da matrícula', 'cartorio' => 'o número do cartório', 'municipio' => 'o município'] as $campo => $rotulo) {
            $imovel[$campo] = trim((string) ($bruto[$campo] ?? ''));
            if ($imovel[$campo] === '') {
                throw new \RuntimeException("Informe {$rotulo} do imóvel do fiador.");
            }
        }
        $imovel['uf'] = strtoupper(trim((string) ($bruto['uf'] ?? '')));
        if (! in_array($imovel['uf'], ComposicaoEssencial::UFS, true)) {
            throw new \RuntimeException('Informe a UF do imóvel do fiador.');
        }

        $nascimento = (string) ($entrada['nascimento'] ?? '');

        return [
            'documento' => $doc,
            'tipo_pessoa' => strlen($doc) === 11 ? 'PF' : 'PJ',
            'nome' => $nome,
            'nascimento' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $nascimento) ? $nascimento : null,
            'imovel' => $imovel,
        ];
    }

    /** Emolumento cotado da visualização da matrícula do fiador (repasse). */
    public function emolumento(array $fiador): float
    {
        $valor = $this->imovel->emolumento($fiador['imovel']);
        if ($valor === null) {
            throw new \RuntimeException(PedidoRelatorioImovel::SEM_COTACAO);
        }

        return $valor;
    }

    /** Motivo que impede pedir a matrícula do fiador agora, ou null. Checado ANTES do débito. */
    public function bloqueio(User $owner, array $fiador, bool $isento): ?string
    {
        if (! $isento && ExigeDeposito::bloqueada('registradores_matricula', (int) $owner->id)) {
            return ExigeDeposito::MOTIVO;
        }
        // Fonte pausada ou com o breaker aberto: o lote a excluiria e o cliente pagaria sem ato.
        if (! in_array('registradores_matricula', app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis(), true)) {
            return self::INDISPONIVEL;
        }
        $fonte = $this->registry->get('registradores_matricula');
        if (! $fonte instanceof RegistradoresMatriculaFonte) {
            return PedidoRelatorioImovel::SEM_COTACAO;
        }

        // Duplicata na nossa conta PJ (pode ser de OUTRO cliente) e caixa do ONR.
        return $fonte->motivoVendaBloqueada($this->imovel->alvoImovel($fiador['imovel']) + ['user_id' => $owner->id]);
    }
}
