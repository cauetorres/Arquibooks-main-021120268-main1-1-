<?php

namespace ArquiBooks\Controllers;

use ArquiBooks\Services\NotificacaoEmprestimoService;

/**
 * Controller de E-mails Automáticos (lista e processa envios automáticos de cobrança/lembrete).
 */
final class NotificacaoController
{
    public function __construct(private \Db $db)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarAutomaticos(): array
    {
        NotificacaoEmprestimoService::processarPendentes($this->db);

        return $this->db->query(
            'SELECT n.id_notificacao_emprestimo AS id,
                    p.nm_pessoa AS pessoa,
                    p.nm_email AS email,
                    l.nm_livro AS livro,
                    n.ds_gatilho AS gatilho,
                    n.dt_notificacao_emprestimo AS enviadoEm
             FROM tb_notificacao_emprestimo n
             INNER JOIN tb_emprestimo e ON e.id_emprestimo = n.id_emprestimo
             INNER JOIN tb_pessoa p ON p.id_pessoa = e.id_pessoa
             INNER JOIN tb_livro l ON l.id_livro = e.id_livro
             ORDER BY n.dt_notificacao_emprestimo DESC'
        );
    }

    /**
     * @return array{verificados: int, enviados: int, erros: int}
     */
    public function processarAutomaticos(): array
    {
        return NotificacaoEmprestimoService::processarPendentes($this->db);
    }
}
