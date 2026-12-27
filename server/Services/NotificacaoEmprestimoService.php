<?php

namespace ArquiBooks\Services;

use DateTimeImmutable;

/**
 * Regras de gatilho e processamento de envio de e-mails automáticos de empréstimos.
 * Gatilhos suportados: 2 dias antes, no dia do vencimento e após o atraso.
 */
final class NotificacaoEmprestimoService
{
    public const GATILHO_2_DIAS_ANTES = '2_dias_antes';
    public const GATILHO_NO_DIA = 'no_dia';
    public const GATILHO_ATRASADO = 'atrasado';

    public static function identificarGatilho(string $dataPrevista, ?string $dataReferencia = null): ?string
    {
        $prevista = new DateTimeImmutable(substr($dataPrevista, 0, 10));
        $ref = new DateTimeImmutable($dataReferencia ? substr($dataReferencia, 0, 10) : date('Y-m-d'));

        $diffDias = (int) $ref->diff($prevista)->format('%r%a');

        if ($diffDias === 2) {
            return self::GATILHO_2_DIAS_ANTES;
        }
        if ($diffDias === 0) {
            return self::GATILHO_NO_DIA;
        }
        if ($diffDias < 0) {
            return self::GATILHO_ATRASADO;
        }

        return null;
    }

    /**
     * Garante que a tabela tb_notificacao_emprestimo possua a coluna ds_gatilho.
     */
    public static function garantirColunaGatilho(\Db $db): void
    {
        $col = $db->query(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'tb_notificacao_emprestimo'
               AND COLUMN_NAME = 'ds_gatilho'"
        );
        if (empty($col)) {
            $db->query("ALTER TABLE tb_notificacao_emprestimo ADD COLUMN ds_gatilho VARCHAR(30) NULL AFTER id_emprestimo");
        }
    }

    /**
     * Verifica empréstimos em aberto, envia e-mails pendentes e registra em tb_notificacao_emprestimo.
     *
     * @return array{verificados: int, enviados: int, erros: int}
     */
    public static function processarPendentes(\Db $db, ?EmailService $mailer = null): array
    {
        self::garantirColunaGatilho($db);
        $mailer ??= new EmailService();

        $emprestimos = $db->query(
            "SELECT e.id_emprestimo AS idEmprestimo,
                    e.dt_emprestimo AS dataEmprestimo,
                    e.dt_devolucao_prevista AS dataPrevista,
                    p.nm_pessoa AS pessoa,
                    p.nm_email AS email,
                    l.nm_livro AS livro
             FROM tb_emprestimo e
             INNER JOIN tb_pessoa p ON p.id_pessoa = e.id_pessoa
             INNER JOIN tb_livro l ON l.id_livro = e.id_livro
             WHERE e.dt_devolucao IS NULL
               AND p.nm_email IS NOT NULL
               AND TRIM(p.nm_email) <> ''"
        );

        $hoje = date('Y-m-d');
        $verificados = count($emprestimos);
        $enviados = 0;
        $erros = 0;

        foreach ($emprestimos as $emp) {
            $gatilho = self::identificarGatilho((string) $emp['dataPrevista'], $hoje);
            if ($gatilho === null) {
                continue;
            }

            $jaEnviado = $db->query(
                'SELECT id_notificacao_emprestimo FROM tb_notificacao_emprestimo
                 WHERE id_emprestimo = ? AND ds_gatilho = ? LIMIT 1',
                [(int) $emp['idEmprestimo'], $gatilho]
            );
            if (!empty($jaEnviado)) {
                continue;
            }

            [$assunto, $corpo] = self::montarMensagem(
                (string) $emp['pessoa'],
                (string) $emp['livro'],
                (string) $emp['dataEmprestimo'],
                (string) $emp['dataPrevista'],
                $gatilho
            );

            $resultado = $mailer->enviar((string) $emp['email'], (string) $emp['pessoa'], $assunto, $corpo);
            if ($resultado['ok']) {
                $db->query(
                    'INSERT INTO tb_notificacao_emprestimo (id_emprestimo, ds_gatilho) VALUES (?, ?)',
                    [(int) $emp['idEmprestimo'], $gatilho]
                );
                $enviados++;
            } else {
                $erros++;
                if (!empty($resultado['erro'])) {
                    error_log('[ArquiBooks Email] Falha ao enviar para ' . $emp['email'] . ': ' . $resultado['erro']);
                }
            }
        }

        return [
            'verificados' => $verificados,
            'enviados' => $enviados,
            'erros' => $erros,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function montarMensagem(
        string $pessoa,
        string $livro,
        string $dataEmprestimo,
        string $dataPrevista,
        string $gatilho
    ): array {
        $dataEmpBr = implode('/', array_reverse(explode('-', substr($dataEmprestimo, 0, 10))));
        $dataPrevBr = implode('/', array_reverse(explode('-', substr($dataPrevista, 0, 10))));

        return match ($gatilho) {
            self::GATILHO_2_DIAS_ANTES => [
                "Aviso de vencimento: livro \"$livro\"",
                "Olá, {$pessoa}!\n\nO empréstimo do livro \"{$livro}\", realizado em {$dataEmpBr}, está para vencer em 2 dias (previsto para {$dataPrevBr}).\nPor favor, devolva ou renove dentro do prazo.\n\nAtenciosamente,\nBiblioteca ArquiBooks",
            ],
            self::GATILHO_NO_DIA => [
                "Aviso de vencimento hoje: livro \"$livro\"",
                "Olá, {$pessoa}!\n\nO empréstimo do livro \"{$livro}\", realizado em {$dataEmpBr}, vence hoje ({$dataPrevBr}).\nPor favor, realize a devolução ou renovação na biblioteca.\n\nAtenciosamente,\nBiblioteca ArquiBooks",
            ],
            default => [
                "Aviso de atraso: livro \"$livro\"",
                "Olá, {$pessoa}!\n\nO empréstimo do livro \"{$livro}\", realizado em {$dataEmpBr} (com devolução prevista para {$dataPrevBr}), está atrasado.\nPor favor, compareça à biblioteca para regularizar a devolução.\n\nAtenciosamente,\nBiblioteca ArquiBooks",
            ],
        };
    }
}
