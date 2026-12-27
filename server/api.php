<?php
// API do ArquiBooks (JSON). Mesmas rotas e regras da versão em Node, agora em PHP + MySQL (PDO).
require_once __DIR__ . '/util.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/Services/EmailService.php';
require_once __DIR__ . '/Services/NotificacaoEmprestimoService.php'; // gatilhos dos e-mails automáticos (2 dias antes, no dia, atrasado)
require_once __DIR__ . '/Controllers/NotificacaoController.php'; // lista dos e-mails automáticos enviados

use ArquiBooks\Controllers\NotificacaoController;

// Tabelas que entram no backup, na ordem em que podem ser recriadas (uma depende da anterior). tb_token (sessões) fica de fora.
const TABELAS_BACKUP = [
    'tb_escola', 'tb_permissao', 'tb_perfil', 'tb_unidade', 'tb_curso', 'tb_pessoa', 'tb_usuario',
    'tb_autor', 'tb_livro', 'tb_tipo_divida', 'tb_emprestimo', 'tb_notificacao_emprestimo',
];

// Capas dos livros (opcionais): as imagens ficam nesta pasta e o banco guarda só o nome do arquivo (tb_livro.nm_capa)
const DIR_CAPAS = RAIZ . '/uploads/capas';
const MAX_CAPA_BYTES = 2 * 1024 * 1024;

// remove o arquivo de uma capa (o nome vem do banco; só aceita nomes simples, sem caminho)
function apagarArquivoCapa(?string $nome): void
{
    if ($nome && preg_match('/^[A-Za-z0-9._-]+$/', $nome) && is_file(DIR_CAPAS . '/' . $nome)) {
        @unlink(DIR_CAPAS . '/' . $nome);
    }
}

const SELECT_EMPRESTIMO = '
  SELECT e.id_emprestimo, e.dt_emprestimo, e.dt_devolucao_prevista, e.dt_devolucao,
         e.ds_estado_livro, e.vl_total_devida, e.nr_renovacoes,
         p.id_pessoa, p.nm_pessoa, p.id_geral, p.nm_tipo, c.nm_curso, c.nm_periodo,
         l.cd_tombo, l.nm_livro, a.nm_autor
  FROM tb_emprestimo e
  JOIN tb_pessoa p ON p.id_pessoa = e.id_pessoa
  LEFT JOIN tb_curso c ON c.id_curso = p.id_curso
  JOIN tb_livro l ON l.id_livro = e.id_livro
  LEFT JOIN tb_autor a ON a.id_autor = l.id_autor';

const SELECT_PESSOA = "
    SELECT p.id_pessoa, p.nm_pessoa, p.nm_email, p.id_geral, p.nm_tipo,
           c.nm_curso, c.nm_modulo, c.nm_periodo
    FROM tb_pessoa p
    JOIN tb_perfil pf ON pf.id_perfil = p.id_perfil
    LEFT JOIN tb_curso c ON c.id_curso = p.id_curso
    WHERE pf.nm_perfil = 'Pessoa'";

function mapEmprestimo(array $r): array
{
    return [
        'id' => (int) $r['id_emprestimo'],
        'rm' => $r['id_geral'],
        'pessoa' => $r['nm_pessoa'],
        'tipo' => $r['nm_tipo'] ?: 'Aluno',
        'turma' => $r['nm_curso'] ?: '',
        'periodo' => $r['nm_periodo'] ?: '',
        'tombo' => (int) $r['cd_tombo'],
        'livro' => $r['nm_livro'],
        'autor' => $r['nm_autor'] ?: '',
        'emprestimo' => substr((string) $r['dt_emprestimo'], 0, 10),
        'previsao' => substr((string) $r['dt_devolucao_prevista'], 0, 10),
        'devolucao' => $r['dt_devolucao'] ? substr((string) $r['dt_devolucao'], 0, 10) : null,
        'estado' => $r['ds_estado_livro'] ?: '',
        'multa' => (float) ($r['vl_total_devida'] ?: 0),
        'renovacoes' => (int) ($r['nr_renovacoes'] ?: 0),
        'status' => statusEmprestimo($r['dt_devolucao_prevista'], $r['dt_devolucao']),
    ];
}

function validarPessoa(array $b): array
{
    $tipo = txt($b['tipo'] ?? null) ?: 'Aluno';
    if (!in_array($tipo, TIPOS_PESSOA, true)) {
        throw erro(400, 'Tipo de pessoa inválido.');
    }
    $ehAluno = $tipo === 'Aluno';
    $a = [
        'tipo' => $tipo,
        'nome' => txt($b['nome'] ?? null),
        'rm' => txt($b['rm'] ?? null),
        'email' => txt($b['email'] ?? null),
        // turma, módulo e período só fazem sentido para aluno
        'turma' => $ehAluno ? txt($b['turma'] ?? null) : '',
        'modulo' => $ehAluno ? txt($b['modulo'] ?? null) : '',
        'periodo' => $ehAluno ? txt($b['periodo'] ?? null) : '',
    ];
    if ($a['nome'] === '') {
        throw erro(400, 'Informe o nome da pessoa.');
    }
    // aluno precisa do RM; para os outros tipos o código é opcional (se ficar vazio, o sistema gera um)
    if ($ehAluno && $a['rm'] === '') {
        throw erro(400, 'Informe o RM do aluno.');
    }
    if (tam($a['rm']) > 10) {
        throw erro(400, 'O RM/registro pode ter no máximo 10 caracteres.');
    }
    if (!emailOk($a['email'])) {
        throw erro(400, 'Informe um e-mail válido.');
    }
    if ($ehAluno && $a['turma'] === '') {
        throw erro(400, 'Digite a turma do aluno.');
    }
    if (tam($a['turma']) > 30) {
        throw erro(400, 'A turma pode ter no máximo 30 caracteres.');
    }
    if (tam($a['modulo']) > 10) {
        throw erro(400, 'O módulo pode ter no máximo 10 caracteres.');
    }
    if (tam($a['periodo']) > 10) {
        throw erro(400, 'O período pode ter no máximo 10 caracteres.');
    }
    return $a;
}

function validarLivro(array $b): array
{
    $l = [
        'tombo' => (int) soDigitos($b['tombo'] ?? null),
        'titulo' => txt($b['titulo'] ?? null),
        'autor' => txt($b['autor'] ?? null),
        'adquirido' => txt($b['adquirido'] ?? null) ?: hoje(),
        'observacao' => txt($b['observacao'] ?? null),
        'genero' => txt($b['genero'] ?? null),
    ];
    if (!$l['tombo']) {
        throw erro(400, 'Informe o número do tombo.');
    }
    if ($l['titulo'] === '') {
        throw erro(400, 'Informe o título do livro.');
    }
    if (tam($l['titulo']) > 100) {
        throw erro(400, 'O título pode ter no máximo 100 caracteres.');
    }
    if ($l['autor'] === '') {
        throw erro(400, 'Informe o autor.');
    }
    if (tam($l['autor']) > 100) {
        throw erro(400, 'O nome do autor pode ter no máximo 100 caracteres.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $l['adquirido'])) {
        throw erro(400, 'Data de aquisição inválida.');
    }
    if (tam($l['observacao']) > 255) {
        throw erro(400, 'A observação pode ter no máximo 255 caracteres.');
    }
    if (tam($l['genero']) > 50) {
        throw erro(400, 'O gênero pode ter no máximo 50 caracteres.');
    }
    return $l;
}

function perfilId(callable $q, string $nome)
{
    $r = $q('SELECT id_perfil FROM tb_perfil WHERE nm_perfil = ?', [$nome]);
    if (!$r) {
        throw erro(500, "Perfil \"$nome\" não encontrado no banco.");
    }
    return $r[0]['id_perfil'];
}

function cursoId(callable $q, array $a)
{
    $ex = $q(
        "SELECT id_curso FROM tb_curso
         WHERE nm_curso = ? AND COALESCE(nm_modulo, '') = ? AND COALESCE(nm_periodo, '') = ?",
        [$a['turma'], $a['modulo'], $a['periodo']]
    );
    if ($ex) {
        return $ex[0]['id_curso'];
    }
    $r = $q('INSERT INTO tb_curso (nm_curso, nm_modulo, nm_periodo) VALUES (?, ?, ?)', [
        $a['turma'],
        $a['modulo'] !== '' ? $a['modulo'] : null,
        $a['periodo'] !== '' ? $a['periodo'] : null,
    ]);
    return $r['insertId'];
}

// Código automático para quem não é aluno e não informou registro: P0001, P0002... (único)
function codigoAutomatico(callable $q, string $tipo): string
{
    $pre = PREFIXO_TIPO[$tipo] ?? 'X';
    $usados = $q('SELECT id_geral FROM tb_pessoa WHERE id_geral LIKE ?', [$pre . '%']);
    $n = 0;
    foreach ($usados as $u) {
        if (preg_match('/^' . preg_quote($pre, '/') . '(\d+)$/', (string) $u['id_geral'], $m)) {
            $n = max($n, (int) $m[1]);
        }
    }
    return $pre . str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT);
}

function autorId(callable $q, string $nome)
{
    $ex = $q('SELECT id_autor FROM tb_autor WHERE nm_autor = ?', [$nome]);
    if ($ex) {
        return $ex[0]['id_autor'];
    }
    return $q('INSERT INTO tb_autor (nm_autor) VALUES (?)', [$nome])['insertId'];
}

// Pessoa de um empréstimo: o RM é opcional. Se a pessoa foi escolhida na lista (pessoaId), vale ela; senão vale o RM digitado.
function pessoaDoEmprestimo(callable $q, array $body): array
{
    $idPessoa = (int) ($body['pessoaId'] ?? 0);
    $rm = txt($body['rm'] ?? null);
    if ($idPessoa > 0) {
        $al = $q(SELECT_PESSOA . ' AND p.id_pessoa = ?', [$idPessoa]);
        if (!$al) {
            throw erro(404, 'Pessoa escolhida não encontrada.');
        }
        return $al;
    }
    $al = $q(SELECT_PESSOA . ' AND p.id_geral = ?', [$rm]);
    if (!$al) {
        throw erro(404, 'Nenhuma pessoa encontrada com esse RM.');
    }
    return $al;
}

function checarDuplicidadePessoa(callable $q, array $a, int $idAtual = 0): void
{
    if ($q('SELECT id_pessoa FROM tb_pessoa WHERE id_geral = ? AND id_pessoa <> ?', [$a['rm'], $idAtual])) {
        throw erro(409, 'Já existe uma pessoa com esse RM.');
    }
}

// Regra de espera: quem chegou ao limite de renovações de uma obra só pode pegá-la de novo
// ESPERA_DIAS dias depois da devolução ("mesma obra" = mesmo título, qualquer exemplar).
function checarEspera(callable $q, $idPessoa, $idLivro): void
{
    $lv = $q('SELECT nm_livro FROM tb_livro WHERE id_livro = ?', [$idLivro]);
    if (!$lv) {
        return;
    }
    $r = $q(
        'SELECT MAX(e.dt_devolucao) AS ultima FROM tb_emprestimo e JOIN tb_livro l ON l.id_livro = e.id_livro
         WHERE e.id_pessoa = ? AND l.nm_livro = ? AND e.dt_devolucao IS NOT NULL AND e.nr_renovacoes >= ?',
        [$idPessoa, $lv[0]['nm_livro'], MAX_RENOVACOES]
    );
    if (!$r[0]['ultima']) {
        return;
    }
    $libera = addDias(substr((string) $r[0]['ultima'], 0, 10), ESPERA_DIAS);
    if (diffDias($libera, hoje()) > 0) {
        throw erro(
            409,
            'Essa pessoa usou as ' . MAX_RENOVACOES . ' renovações de "' . $lv[0]['nm_livro'] . '". Ela poderá retirar essa obra de novo a partir de ' . dataBR($libera) . '.'
        );
    }
}

function devolver(Db $db, int $id, array $body): array
{
    $estado = txt($body['estado'] ?? null);
    // '' (devolvido normal) | 'Dano' (avariado) | 'Perda' ou 'Roubo' (extraviado: o livro não volta)
    $ocorrencia = txt($body['ocorrencia'] ?? null);
    if (!in_array($ocorrencia, ['', 'Dano', 'Perda', 'Roubo'], true)) {
        throw erro(400, 'Ocorrência inválida.');
    }
    $extravio = $ocorrencia === 'Perda' || $ocorrencia === 'Roubo';
    if (tam($estado) > 255) {
        throw erro(400, 'O estado do livro pode ter no máximo 255 caracteres.');
    }

    // valores de multa ausentes (banco recriado com o site ligado): refaz antes de calcular
    if ((int) $db->query('SELECT COUNT(*) AS c FROM tb_tipo_divida')[0]['c'] < 3) {
        $db->garantirBase();
    }

    return $db->tx(function ($q) use ($id, $estado, $ocorrencia, $extravio) {
        $e = $q(
            'SELECT e.id_emprestimo, e.id_livro, e.dt_devolucao, e.dt_devolucao_prevista, p.nm_pessoa
             FROM tb_emprestimo e JOIN tb_pessoa p ON p.id_pessoa = e.id_pessoa WHERE e.id_emprestimo = ?',
            [$id]
        );
        if (!$e) {
            throw erro(404, 'Empréstimo não encontrado.');
        }
        if ($e[0]['dt_devolucao']) {
            throw erro(409, 'Esse empréstimo já foi devolvido.');
        }

        $tipos = $q('SELECT id_tipo_divida, nm_divida, vl_divida FROM tb_tipo_divida');
        $tipo = function (string $nome) use ($tipos) {
            foreach ($tipos as $t) {
                if ($t['nm_divida'] === $nome) {
                    return $t;
                }
            }
            return null;
        };
        $diasAtraso = max(0, diffDias(hoje(), (string) $e[0]['dt_devolucao_prevista']));

        $multa = 0.0;
        $idTipo = null;
        // Cobrado: multa de atraso por dia (qualquer devolução) + multa de avaria/extravio, se a biblioteca definiu um valor.
        if ($diasAtraso > 0 && $tipo('Atraso')) {
            $multa += $diasAtraso * (float) $tipo('Atraso')['vl_divida'];
            $idTipo = $tipo('Atraso')['id_tipo_divida'];
        }
        $nomeDivida = $extravio ? 'Perda' : $ocorrencia;
        if ($nomeDivida !== '' && $tipo($nomeDivida)) {
            // multa da ocorrência: valor definido pela pessoa responsável (0 = sem cobrança)
            $multa += (float) $tipo($nomeDivida)['vl_divida'];
            $idTipo = $tipo($nomeDivida)['id_tipo_divida'];
        }
        $multa = round($multa * 100) / 100;

        $motivo = $ocorrencia === 'Roubo' ? 'roubo' : 'perda';
        $dataBr = dataBR(hoje());
        $estadoFinal = $extravio
            ? mb_substr("Extraviado ($motivo)" . ($estado !== '' ? ' - ' . $estado : ''), 0, 255, 'UTF-8')
            : ($estado !== '' ? $estado : null);

        $q(
            'UPDATE tb_emprestimo SET dt_devolucao = ?, ds_estado_livro = ?, vl_total_devida = ?, id_tipo_divida = ? WHERE id_emprestimo = ?',
            [hoje(), $estadoFinal, $multa ?: null, $idTipo, $id]
        );

        // o livro vai para Avariado/Extraviado (não volta a ser emprestável) e fica o registro do que houve
        $novoStatus = 'Disponível';
        $obsLivro = null;
        if ($extravio) {
            $novoStatus = 'Extraviado';
            $obsLivro = "Extraviado ($motivo) - pessoa {$e[0]['nm_pessoa']} - $dataBr" . ($estado !== '' ? ' - ' . $estado : '');
        } elseif ($ocorrencia === 'Dano') {
            $novoStatus = 'Avariado';
            $obsLivro = "Avariado - devolvido por {$e[0]['nm_pessoa']} em $dataBr" . ($estado !== '' ? ' - ' . $estado : '');
        }
        $q('UPDATE tb_livro SET nm_status_livro = ?, ds_status_livro = COALESCE(?, ds_status_livro) WHERE id_livro = ?', [
            $novoStatus,
            $obsLivro !== null ? mb_substr($obsLivro, 0, 255, 'UTF-8') : null,
            $e[0]['id_livro'],
        ]);
        return ['ok' => true, 'multa' => $multa, 'diasAtraso' => $diasAtraso, 'extravio' => $extravio];
    });
}

// Monta a tabela de rotas. Cada rota: [método, regex, nomes dos parâmetros, função, pública?]
function montarRotas(Db $db): array
{
    $rotas = [];
    $rota = function (string $metodo, string $padrao, callable $fn, bool $publica = false) use (&$rotas) {
        $nomes = [];
        $re = '#^' . preg_replace_callback('/:([a-z]+)/i', function ($m) use (&$nomes) {
            $nomes[] = $m[1];
            return '([^/]+)';
        }, $padrao) . '/?$#';
        $rotas[] = ['metodo' => $metodo, 're' => $re, 'nomes' => $nomes, 'fn' => $fn, 'publica' => $publica];
    };

    // Se o banco foi recriado com o site ligado (ex.: o .sql rodado de novo no phpMyAdmin), os perfis somem.
    // Aqui eles são refeitos na hora, antes de abrir a transação do cadastro.
    $garantirPerfil = function (string $nome) use ($db) {
        if (!$db->query('SELECT id_perfil FROM tb_perfil WHERE nm_perfil = ?', [$nome])) {
            $db->garantirBase();
        }
    };

    // ================= AUTENTICAÇÃO =================
    $rota('POST', '/auth/login', function ($c) use ($db) {
        $b = $c['body'];
        $email = mb_strtolower(txt($b['email'] ?? null), 'UTF-8');
        $senha = (string) ($b['senha'] ?? '');
        $u = $db->query(
            'SELECT u.id_usuario, u.cd_password, p.nm_pessoa
             FROM tb_usuario u JOIN tb_pessoa p ON p.id_pessoa = u.id_pessoa
             WHERE u.nm_login = ?',
            [$email]
        );
        if (!$u || !confereSenha($senha, (string) $u[0]['cd_password'])) {
            throw erro(401, 'E-mail ou senha incorretos.');
        }
        $token = bin2hex(random_bytes(32));
        $db->query('INSERT INTO tb_token (cd_token, id_usuario) VALUES (?, ?)', [$token, $u[0]['id_usuario']]);
        $db->query('UPDATE tb_usuario SET dt_acesso = ? WHERE id_usuario = ?', [agora(), $u[0]['id_usuario']]);
        return ['token' => $token, 'usuario' => ['nome' => $u[0]['nm_pessoa'], 'email' => $email]];
    }, true);

    $rota('POST', '/auth/cadastro', function ($c) use ($db, $garantirPerfil) {
        $b = $c['body'];
        $nome = txt($b['nome'] ?? null);
        $email = mb_strtolower(txt($b['email'] ?? null), 'UTF-8');
        $senha = (string) ($b['senha'] ?? '');
        if ($nome === '') {
            throw erro(400, 'Informe o nome.');
        }
        if (!emailOk($email)) {
            throw erro(400, 'Informe um e-mail válido.');
        }
        if (tam($senha) < 6) {
            throw erro(400, 'A senha deve ter pelo menos 6 caracteres.');
        }
        if ($db->query('SELECT id_usuario FROM tb_usuario WHERE nm_login = ?', [$email])) {
            throw erro(409, 'Já existe uma conta com esse e-mail.');
        }
        $hash = hashSenha($senha);
        $garantirPerfil('Admin');
        $db->tx(function ($q) use ($nome, $email, $hash) {
            $un = $q('SELECT id_unidade FROM tb_unidade ORDER BY id_unidade LIMIT 1');
            $p = $q(
                'INSERT INTO tb_pessoa (nm_pessoa, nm_email, id_perfil, id_unidade) VALUES (?, ?, ?, ?)',
                [$nome, $email, perfilId($q, 'Admin'), $un[0]['id_unidade'] ?? null]
            );
            $q(
                'INSERT INTO tb_usuario (nm_login, cd_password, id_pessoa, dt_criacacao_usuario) VALUES (?, ?, ?, ?)',
                [$email, $hash, $p['insertId'], agora()]
            );
        });
        return ['ok' => true];
    }, true);

    $rota('POST', '/auth/logout', function ($c) use ($db) {
        $db->query('DELETE FROM tb_token WHERE cd_token = ?', [$c['token']]);
        return ['ok' => true];
    });

    $rota('GET', '/auth/me', fn($c) => ['usuario' => $c['usuario']]);

    // E-mails automáticos enviados (quem recebeu e quando foi enviado)
    $notificacaoController = new NotificacaoController($db);
    $rota('GET', '/notificacoes-automaticas', fn() => $notificacaoController->listarAutomaticos());
    $rota('POST', '/notificacoes-automaticas/processar', fn() => $notificacaoController->processarAutomaticos());

    // ================= DASHBOARD =================
    // GET /dashboard?mes=AAAA-MM&tipo=&turma=&periodo=&status=&autor=&genero=   (tudo opcional; sem "mes" = mês atual)
    // Filtros: tipo (Aluno/Professor/...), turma (nome do curso), periodo, status do empréstimo
    // (devolvido | atrasado | vencendo | no-prazo | ativo), autor (id) e genero (texto).
    // Todos valem para os dados de EMPRÉSTIMOS (emprestados, devolvidos, gráficos e últimos empréstimos).
    // Autor e gênero valem também para os totais do acervo (total, disponíveis, avariados, extraviados).
    //
    // O que muda conforme o mês escolhido: devolvidosMes, porMes (6 meses até o escolhido),
    // porSemana (8 semanas seg-dom até a semana do último dia do mês) e ultimos (até o fim do mês).
    // O que NÃO muda: emprestados, disponiveis, total, avariados, extraviados e outros
    // (o banco guarda só a situação atual de cada livro, sem histórico).
    $rota('GET', '/dashboard', function ($c) use ($db) {
        $NOMES_MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
        $MESES = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
        $mesHoje = date('Y-m');

        $mes = txt($c['query']['mes'] ?? null) ?: $mesHoje;
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
            throw erro(400, 'Mês inválido. Use o formato AAAA-MM.');
        }
        if (strcmp($mes, $mesHoje) > 0) {
            throw erro(400, 'Não é possível consultar um mês que ainda não chegou.');
        }
        $ano = (int) substr($mes, 0, 4);
        $m = (int) substr($mes, 5, 2);
        $ehMesAtual = $mes === $mesHoje;

        $primeiro = new DateTimeImmutable(sprintf('%04d-%02d-01', $ano, $m));
        $inicioMes = $primeiro->format('Y-m-d');
        $inicioProximoMes = $primeiro->modify('+1 month')->format('Y-m-d'); // limite superior (exclusivo)
        $inicio6 = $primeiro->modify('-5 months')->format('Y-m-d'); // 1º dia do 6º mês, contando o escolhido

        // ---- filtros (só afetam os dados de empréstimos) ----
        $ligacoes = ' FROM tb_emprestimo e
            JOIN tb_pessoa p ON p.id_pessoa = e.id_pessoa
            LEFT JOIN tb_curso c ON c.id_curso = p.id_curso
            JOIN tb_livro l ON l.id_livro = e.id_livro ';
        $cond = '';
        $fp = [];
        $filtros = [];
        $tipo = txt($c['query']['tipo'] ?? null);
        if ($tipo !== '') {
            if (!in_array($tipo, TIPOS_PESSOA, true)) {
                throw erro(400, 'Tipo de pessoa inválido.');
            }
            $cond .= ' AND p.nm_tipo = ?';
            $fp[] = $tipo;
            $filtros['tipo'] = $tipo;
        }
        $turma = txt($c['query']['turma'] ?? null);
        if ($turma !== '') {
            $cond .= ' AND c.nm_curso = ?';
            $fp[] = $turma;
            $filtros['turma'] = $turma;
        }
        $periodo = txt($c['query']['periodo'] ?? null);
        if ($periodo !== '') {
            $cond .= ' AND c.nm_periodo = ?';
            $fp[] = $periodo;
            $filtros['periodo'] = $periodo;
        }
        $autorId = (int) ($c['query']['autor'] ?? 0);
        if ($autorId > 0) {
            $cond .= ' AND l.id_autor = ?';
            $fp[] = $autorId;
            $filtros['autor'] = $autorId;
        }
        $generoF = txt($c['query']['genero'] ?? null);
        if ($generoF !== '') {
            $cond .= ' AND l.nm_genero = ?';
            $fp[] = $generoF;
            $filtros['genero'] = $generoF;
        }
        $statusF = txt($c['query']['status'] ?? null);
        if ($statusF !== '') {
            $h0 = hoje();
            $h2 = addDias($h0, 2);
            switch ($statusF) {
                case 'devolvido':
                    $cond .= ' AND e.dt_devolucao IS NOT NULL';
                    break;
                case 'ativo':
                    $cond .= ' AND e.dt_devolucao IS NULL';
                    break;
                case 'atrasado':
                    $cond .= ' AND e.dt_devolucao IS NULL AND e.dt_devolucao_prevista < ?';
                    $fp[] = $h0;
                    break;
                case 'vencendo':
                    $cond .= ' AND e.dt_devolucao IS NULL AND e.dt_devolucao_prevista >= ? AND e.dt_devolucao_prevista <= ?';
                    array_push($fp, $h0, $h2);
                    break;
                case 'no-prazo':
                    $cond .= ' AND e.dt_devolucao IS NULL AND e.dt_devolucao_prevista > ?';
                    $fp[] = $h2;
                    break;
                default:
                    throw erro(400, 'Status de empréstimo inválido.');
            }
            $filtros['status'] = $statusF;
        }

        // opções dos filtros (listas para os <select>)
        $opTurmas = array_map(fn($r) => $r['nm_curso'], $db->query("SELECT DISTINCT nm_curso FROM tb_curso WHERE nm_curso IS NOT NULL AND nm_curso <> '' ORDER BY nm_curso"));
        $opPeriodos = array_map(fn($r) => $r['nm_periodo'], $db->query("SELECT DISTINCT nm_periodo FROM tb_curso WHERE nm_periodo IS NOT NULL AND nm_periodo <> '' ORDER BY nm_periodo"));
        $opGeneros = array_map(fn($r) => $r['nm_genero'], $db->query("SELECT DISTINCT nm_genero FROM tb_livro WHERE nm_genero IS NOT NULL AND nm_genero <> '' ORDER BY nm_genero"));
        $opAutores = array_map(fn($r) => ['id' => (int) $r['id_autor'], 'nome' => $r['nm_autor']], $db->query("SELECT id_autor, nm_autor FROM tb_autor WHERE nm_autor IS NOT NULL AND nm_autor <> '' ORDER BY nm_autor"));

        // ---- situação atual do acervo (não depende do mês) ----
        $condLivro = '';
        $fl = [];
        if ($autorId > 0) {
            $condLivro .= ' AND id_autor = ?';
            $fl[] = $autorId;
        }
        if ($generoF !== '') {
            $condLivro .= ' AND nm_genero = ?';
            $fl[] = $generoF;
        }
        $porStatus = $db->query('SELECT nm_status_livro AS s, COUNT(*) AS c FROM tb_livro WHERE 1 = 1' . $condLivro . ' GROUP BY nm_status_livro', $fl);
        $n = function (string $s) use ($porStatus) {
            foreach ($porStatus as $x) {
                if ($x['s'] === $s) {
                    return (int) $x['c'];
                }
            }
            return 0;
        };
        $total = 0;
        foreach ($porStatus as $x) {
            $total += (int) $x['c'];
        }
        $emprestados = $n('Emprestado');
        $emprestadosLivros = $emprestados;
        if (isset($filtros['tipo']) || isset($filtros['turma']) || isset($filtros['periodo']) || isset($filtros['status'])) {
            // filtro de pessoa/status: conta os empréstimos em aberto que combinam com os filtros
            $ab = $db->query('SELECT COUNT(*) AS c' . $ligacoes . 'WHERE e.dt_devolucao IS NULL' . $cond, $fp);
            $emprestados = (int) $ab[0]['c'];
        }
        $disponiveis = $n('Disponível');

        // ---- devolvidos dentro do mês ----
        $dev = $db->query('SELECT COUNT(*) AS c' . $ligacoes . 'WHERE e.dt_devolucao >= ? AND e.dt_devolucao < ?' . $cond, array_merge([$inicioMes, $inicioProximoMes], $fp));

        // ---- alunos avisados por e-mail automático no mês (pessoas diferentes em tb_notificacao_emprestimo) ----
        try {
            $avisados = $db->query(
                'SELECT COUNT(DISTINCT e.id_pessoa) AS c FROM tb_notificacao_emprestimo n
                 JOIN tb_emprestimo e ON e.id_emprestimo = n.id_emprestimo
                 JOIN tb_pessoa p ON p.id_pessoa = e.id_pessoa
                 LEFT JOIN tb_curso c ON c.id_curso = p.id_curso
                 JOIN tb_livro l ON l.id_livro = e.id_livro
                 WHERE n.dt_notificacao_emprestimo >= ? AND n.dt_notificacao_emprestimo < ?' . $cond,
                array_merge([$inicioMes, $inicioProximoMes], $fp)
            );
            $alunosAvisadosEmail = (int) ($avisados[0]['c'] ?? 0);
        } catch (Throwable $e) {
            $alunosAvisadosEmail = 0; // tabela de notificações ausente
        }

        // ---- empréstimos por mês (6 meses até o mês escolhido) ----
        $datas = $db->query('SELECT e.dt_emprestimo' . $ligacoes . 'WHERE e.dt_emprestimo >= ? AND e.dt_emprestimo < ?' . $cond, array_merge([$inicio6, $inicioProximoMes], $fp));
        $meses = [];
        for ($i = 5; $i >= 0; $i--) {
            $d = $primeiro->modify("-$i months");
            $meses[] = ['chave' => $d->format('Y-m'), 'mes' => $MESES[(int) $d->format('n') - 1], 'total' => 0];
        }
        foreach ($datas as $r) {
            $chave = substr((string) $r['dt_emprestimo'], 0, 7);
            foreach ($meses as &$mm) {
                if ($mm['chave'] === $chave) {
                    $mm['total']++;
                    break;
                }
            }
            unset($mm);
        }

        // ---- empréstimos por semana (segunda a domingo), 8 semanas ----
        // dia de referência: hoje (mês atual) ou o último dia do mês escolhido
        $ref = $ehMesAtual ? new DateTimeImmutable('today') : $primeiro->modify('last day of this month');
        $segunda = $ref->modify('-' . ((int) $ref->format('N') - 1) . ' days');
        $semanas = [];
        for ($i = 7; $i >= 0; $i--) {
            $ini = $segunda->modify('-' . ($i * 7) . ' days');
            $fim = $ini->modify('+6 days');
            $semanas[] = ['ini' => $ini->format('Y-m-d'), 'fim' => $fim->format('Y-m-d'), 'semana' => $ini->format('d/m'), 'total' => 0];
        }
        $datasSem = $db->query('SELECT e.dt_emprestimo' . $ligacoes . 'WHERE e.dt_emprestimo >= ? AND e.dt_emprestimo < ?' . $cond, array_merge([$semanas[0]['ini'], addDias($semanas[7]['fim'], 1)], $fp));
        foreach ($datasSem as $r) {
            $dia = substr((string) $r['dt_emprestimo'], 0, 10);
            foreach ($semanas as &$w) {
                if ($dia >= $w['ini'] && $dia <= $w['fim']) {
                    $w['total']++;
                    break;
                }
            }
            unset($w);
        }

        // ---- últimos empréstimos (até o fim do mês escolhido) ----
        $ultimos = $db->query(SELECT_EMPRESTIMO . ' WHERE e.dt_emprestimo < ?' . $cond . ' ORDER BY e.dt_emprestimo DESC, e.id_emprestimo DESC LIMIT 5', array_merge([$inicioProximoMes], $fp));

        return [
            'emprestados' => $emprestados,
            'disponiveis' => $disponiveis,
            'total' => $total,
            'avariados' => $n('Avariado'),
            'extraviados' => $n('Extraviado'),
            'outros' => $total - $emprestadosLivros - $disponiveis,
            'devolvidosMes' => (int) $dev[0]['c'],
            'alunosAvisadosEmail' => $alunosAvisadosEmail,
            'mes' => $mes, // 'AAAA-MM' do mês de referência
            'mesReferencia' => $NOMES_MESES[$m - 1] . ' ' . $ano, // ex.: 'Outubro 2026'
            'ehMesAtual' => $ehMesAtual,
            'porMes' => array_map(fn($x) => ['mes' => $x['mes'], 'total' => $x['total']], $meses),
            'porSemana' => array_map(fn($x) => ['semana' => $x['semana'], 'ini' => $x['ini'], 'fim' => $x['fim'], 'total' => $x['total']], $semanas),
            'ultimos' => array_map('mapEmprestimo', $ultimos),
            'filtros' => (object) $filtros, // filtros aplicados
            'opcoes' => [
                'tipos' => TIPOS_PESSOA,
                'turmas' => $opTurmas,
                'periodos' => $opPeriodos,
                'generos' => $opGeneros,
                'autores' => $opAutores,
            ],
        ];
    });

    // ================= PESSOAS =================
    $rota('GET', '/pessoas', function () use ($db) {
        $pessoas = $db->query(SELECT_PESSOA . ' ORDER BY p.nm_pessoa');
        $ativos = $db->query('SELECT id_pessoa, dt_devolucao_prevista FROM tb_emprestimo WHERE dt_devolucao IS NULL');
        $h = hoje();
        return array_map(function ($a) use ($ativos, $h) {
            $meus = array_values(array_filter($ativos, fn($e) => (int) $e['id_pessoa'] === (int) $a['id_pessoa']));
            $atrasados = count(array_filter($meus, fn($e) => diffDias((string) $e['dt_devolucao_prevista'], $h) < 0));
            return [
                'id' => (int) $a['id_pessoa'],
                'rm' => $a['id_geral'],
                'tipo' => $a['nm_tipo'] ?: 'Aluno',
                'nome' => $a['nm_pessoa'],
                'email' => $a['nm_email'],
                'turma' => $a['nm_curso'] ?: '',
                'modulo' => $a['nm_modulo'] ?: '',
                'periodo' => $a['nm_periodo'] ?: '',
                'emprestimos' => count($meus),
                'status' => $atrasados > 0 ? 'Bloqueado' : 'Ativo',
            ];
        }, $pessoas);
    });

    $rota('POST', '/pessoas', function ($c) use ($db, $garantirPerfil) {
        $a = validarPessoa($c['body']);
        $garantirPerfil('Pessoa');
        return $db->tx(function ($q) use ($a) {
            if ($a['rm'] === '') {
                $a['rm'] = codigoAutomatico($q, $a['tipo']);
            }
            checarDuplicidadePessoa($q, $a);
            $un = $q('SELECT id_unidade FROM tb_unidade ORDER BY id_unidade LIMIT 1');
            $r = $q(
                'INSERT INTO tb_pessoa (nm_pessoa, nm_email, id_geral, nm_tipo, id_perfil, id_unidade, id_curso)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$a['nome'], $a['email'], $a['rm'], $a['tipo'], perfilId($q, 'Pessoa'), $un[0]['id_unidade'] ?? null, $a['tipo'] === 'Aluno' ? cursoId($q, $a) : null]
            );
            return ['ok' => true, 'id' => $r['insertId'], 'rm' => $a['rm']];
        });
    });

    $rota('PUT', '/pessoas/:id', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        $a = validarPessoa($c['body']);
        return $db->tx(function ($q) use ($id, $a) {
            $ex = $q(SELECT_PESSOA . ' AND p.id_pessoa = ?', [$id]);
            if (!$ex) {
                throw erro(404, 'Pessoa não encontrada.');
            }
            if ($a['rm'] === '') {
                $a['rm'] = $ex[0]['id_geral'] ?: codigoAutomatico($q, $a['tipo']); // mantém o registro que já tinha
            }
            checarDuplicidadePessoa($q, $a, $id);
            $q(
                'UPDATE tb_pessoa SET nm_pessoa = ?, nm_email = ?, id_geral = ?, nm_tipo = ?, id_curso = ? WHERE id_pessoa = ?',
                [$a['nome'], $a['email'], $a['rm'], $a['tipo'], $a['tipo'] === 'Aluno' ? cursoId($q, $a) : null, $id]
            );
            return ['ok' => true];
        });
    });

    $rota('DELETE', '/pessoas/:id', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        if (!$db->query(SELECT_PESSOA . ' AND p.id_pessoa = ?', [$id])) {
            throw erro(404, 'Pessoa não encontrada.');
        }
        if ($db->query('SELECT id_emprestimo FROM tb_emprestimo WHERE id_pessoa = ? LIMIT 1', [$id])) {
            throw erro(409, 'Essa pessoa possui empréstimos registrados e não pode ser excluída.');
        }
        $db->query('DELETE FROM tb_pessoa WHERE id_pessoa = ?', [$id]);
        return ['ok' => true];
    });

    // ================= BUSCA GLOBAL (barra do topo) =================
    // Procura em pessoas (nome, RM/registro, e-mail, turma, tipo), livros (título, autor, tombo) e empréstimos em aberto.
    $rota('GET', '/busca', function ($c) use ($db) {
        $t = txt($c['query']['q'] ?? null);
        if (tam($t) < 2) {
            return ['pessoas' => [], 'livros' => [], 'emprestimos' => []];
        }
        $like = '%' . addcslashes($t, '\\%_') . '%';

        $pessoas = $db->query(
            SELECT_PESSOA . '
               AND (p.nm_pessoa LIKE ? OR p.id_geral LIKE ? OR p.nm_email LIKE ? OR c.nm_curso LIKE ? OR p.nm_tipo LIKE ?)
             ORDER BY p.nm_pessoa LIMIT 5',
            [$like, $like, $like, $like, $like]
        );
        $h = hoje();
        $ids = array_map(fn($p) => (int) $p['id_pessoa'], $pessoas);
        $ativos = $ids
            ? $db->query('SELECT id_pessoa, dt_devolucao_prevista FROM tb_emprestimo WHERE dt_devolucao IS NULL AND id_pessoa IN (?)', [$ids])
            : [];

        $livros = $db->query(
            'SELECT l.id_livro, l.cd_tombo, l.nm_livro, l.nm_status_livro, a.nm_autor
             FROM tb_livro l LEFT JOIN tb_autor a ON a.id_autor = l.id_autor
             WHERE l.nm_livro LIKE ? OR a.nm_autor LIKE ? OR CAST(l.cd_tombo AS CHAR) LIKE ?
             ORDER BY l.nm_livro, l.cd_tombo LIMIT 5',
            [$like, $like, $like]
        );
        $emprestimos = $db->query(
            SELECT_EMPRESTIMO . '
             WHERE e.dt_devolucao IS NULL AND (p.nm_pessoa LIKE ? OR l.nm_livro LIKE ? OR p.id_geral LIKE ?)
             ORDER BY e.dt_devolucao_prevista LIMIT 5',
            [$like, $like, $like]
        );
        return [
            'pessoas' => array_map(function ($p) use ($ativos, $h) {
                $bloq = false;
                foreach ($ativos as $e) {
                    if ((int) $e['id_pessoa'] === (int) $p['id_pessoa'] && diffDias((string) $e['dt_devolucao_prevista'], $h) < 0) {
                        $bloq = true;
                    }
                }
                return [
                    'id' => (int) $p['id_pessoa'],
                    'rm' => $p['id_geral'],
                    'nome' => $p['nm_pessoa'],
                    'tipo' => $p['nm_tipo'] ?: 'Aluno',
                    'turma' => $p['nm_curso'] ?: '',
                    'status' => $bloq ? 'Bloqueado' : 'Ativo',
                ];
            }, $pessoas),
            'livros' => array_map(fn($l) => [
                'id' => (int) $l['id_livro'],
                'tombo' => (int) $l['cd_tombo'],
                'titulo' => $l['nm_livro'],
                'autor' => $l['nm_autor'] ?: '',
                'status' => $l['nm_status_livro'],
            ], $livros),
            'emprestimos' => array_map(function ($r) {
                $e = mapEmprestimo($r);
                return ['id' => $e['id'], 'pessoa' => $e['pessoa'], 'livro' => $e['livro'], 'previsao' => $e['previsao'], 'status' => $e['status']];
            }, $emprestimos),
        ];
    });

    // ================= NOTIFICAÇÕES (sino do topo) =================
    // Geradas na hora a partir dos dados: atrasos, devoluções próximas e livros avariados/extraviados.
    $rota('GET', '/notificacoes', function () use ($db) {
        $ativos = array_map('mapEmprestimo', $db->query(SELECT_EMPRESTIMO . ' WHERE e.dt_devolucao IS NULL ORDER BY e.dt_devolucao_prevista, e.id_emprestimo'));
        $h = hoje();
        $dias = fn(int $n) => $n . ' ' . ($n === 1 ? 'dia' : 'dias');
        $quem = fn($e) => $e['tipo'] === 'Aluno' ? $e['pessoa'] : $e['tipo'] . ' ' . $e['pessoa'];
        $itens = [];
        foreach ($ativos as $e) {
            if ($e['status'] === 'atrasado') {
                $n = diffDias($h, $e['previsao']);
                $itens[] = [
                    'id' => 'atraso-' . $e['id'],
                    'tipo' => 'atraso',
                    'peso' => 1000 + $n,
                    'titulo' => 'Devolução em atraso',
                    'texto' => $quem($e) . ' está há ' . $dias($n) . ' com "' . $e['livro'] . '".',
                    'link' => '/emprestimos',
                    'busca' => $e['pessoa'],
                ];
            } elseif ($e['status'] === 'vencendo') {
                $n = diffDias($e['previsao'], $h);
                $quando = $n === 0 ? 'hoje' : ($n === 1 ? 'amanhã' : 'em ' . $dias($n));
                $itens[] = [
                    'id' => 'vence-' . $e['id'],
                    'tipo' => 'vencendo',
                    'peso' => 500 - $n,
                    'titulo' => 'Devolução próxima',
                    'texto' => $quem($e) . ' deve devolver "' . $e['livro'] . '" ' . $quando . '.',
                    'link' => '/devolucoes',
                    'busca' => $e['pessoa'],
                ];
            }
        }
        $st = $db->query("SELECT nm_status_livro AS s, COUNT(*) AS c FROM tb_livro WHERE nm_status_livro IN ('Avariado', 'Extraviado') GROUP BY nm_status_livro");
        foreach ([['Avariado', 'livros avariados', 'livro avariado'], ['Extraviado', 'livros extraviados', 'livro extraviado']] as [$nome, $plural, $singular]) {
            $cont = 0;
            foreach ($st as $x) {
                if ($x['s'] === $nome) {
                    $cont = (int) $x['c'];
                }
            }
            if ($cont) {
                $itens[] = [
                    'id' => "acervo-$nome-$cont",
                    'tipo' => 'acervo',
                    'peso' => 100,
                    'titulo' => 'Acervo',
                    'texto' => "$cont " . ($cont === 1 ? $singular : $plural) . ' aguardando solução.',
                    'link' => '/devolucoes?aba=ocorrencias',
                    'busca' => '',
                ];
            }
        }
        usort($itens, fn($x, $y) => $y['peso'] <=> $x['peso']);
        return [
            'total' => count($itens),
            'itens' => array_map(function ($i) {
                unset($i['peso']);
                return $i;
            }, $itens),
        ];
    });

    // ================= LIVROS =================
    $rota('GET', '/livros', function () use ($db) {
        $r = $db->query(
            'SELECT l.id_livro, l.cd_tombo, l.nm_livro, l.dt_livro_adquirido, l.nm_status_livro, l.ds_status_livro, l.nm_capa, l.nm_genero, a.nm_autor
             FROM tb_livro l LEFT JOIN tb_autor a ON a.id_autor = l.id_autor
             ORDER BY l.nm_livro, l.cd_tombo'
        );
        return array_map(fn($l) => [
            'id' => (int) $l['id_livro'],
            'tombo' => (int) $l['cd_tombo'],
            'titulo' => $l['nm_livro'],
            'autor' => $l['nm_autor'] ?: '',
            'adquirido' => substr((string) $l['dt_livro_adquirido'], 0, 10),
            'status' => $l['nm_status_livro'],
            'observacao' => $l['ds_status_livro'] ?: '',
            'genero' => $l['nm_genero'] ?: '',
            'capa' => $l['nm_capa'] ? '/capas/' . $l['nm_capa'] : null,
        ], $r);
    });

    $rota('POST', '/livros', function ($c) use ($db) {
        $l = validarLivro($c['body']);
        return $db->tx(function ($q) use ($l) {
            if ($q('SELECT id_livro FROM tb_livro WHERE cd_tombo = ?', [$l['tombo']])) {
                throw erro(409, 'Já existe um livro com esse tombo.');
            }
            $r = $q(
                "INSERT INTO tb_livro (cd_tombo, nm_livro, dt_livro_adquirido, nm_status_livro, ds_status_livro, id_autor, nm_genero)
                 VALUES (?, ?, ?, 'Disponível', ?, ?, ?)",
                [$l['tombo'], $l['titulo'], $l['adquirido'], $l['observacao'] !== '' ? $l['observacao'] : null, autorId($q, $l['autor']), $l['genero'] !== '' ? $l['genero'] : null]
            );
            return ['ok' => true, 'id' => $r['insertId']];
        });
    });

    $rota('PUT', '/livros/:id', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        $body = $c['body'];
        $l = validarLivro($body);
        return $db->tx(function ($q) use ($id, $l, $body) {
            $atual = $q('SELECT id_livro, nm_status_livro FROM tb_livro WHERE id_livro = ?', [$id]);
            if (!$atual) {
                throw erro(404, 'Livro não encontrado.');
            }
            if ($q('SELECT id_livro FROM tb_livro WHERE cd_tombo = ? AND id_livro <> ?', [$l['tombo'], $id])) {
                throw erro(409, 'Já existe um livro com esse tombo.');
            }

            // Status: livro emprestado só muda pela devolução; os demais podem ser ajustados aqui.
            $status = $atual[0]['nm_status_livro'];
            $pedido = txt($body['status'] ?? null);
            if ($status !== 'Emprestado' && $pedido !== '' && $pedido !== $status) {
                if (!in_array($pedido, STATUS_MANUAIS, true)) {
                    throw erro(400, 'Status inválido para o livro.');
                }
                $status = $pedido;
            }
            if (in_array($status, STATUS_COM_MOTIVO, true) && $l['observacao'] === '') {
                throw erro(400, "Para marcar o livro como $status, descreva o motivo na observação.");
            }

            $q(
                'UPDATE tb_livro SET cd_tombo = ?, nm_livro = ?, dt_livro_adquirido = ?, nm_status_livro = ?, ds_status_livro = ?, id_autor = ?, nm_genero = ?
                 WHERE id_livro = ?',
                [$l['tombo'], $l['titulo'], $l['adquirido'], $status, $l['observacao'] !== '' ? $l['observacao'] : null, autorId($q, $l['autor']), $l['genero'] !== '' ? $l['genero'] : null, $id]
            );
            return ['ok' => true];
        });
    });

    $rota('DELETE', '/livros/:id', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        if (!$db->query('SELECT id_livro FROM tb_livro WHERE id_livro = ?', [$id])) {
            throw erro(404, 'Livro não encontrado.');
        }
        if ($db->query('SELECT id_emprestimo FROM tb_emprestimo WHERE id_livro = ? LIMIT 1', [$id])) {
            throw erro(409, 'Esse livro possui empréstimos registrados e não pode ser excluído.');
        }
        $capa = $db->query('SELECT nm_capa FROM tb_livro WHERE id_livro = ?', [$id])[0]['nm_capa'] ?? null;
        $db->query('DELETE FROM tb_livro WHERE id_livro = ?', [$id]);
        apagarArquivoCapa($capa);
        return ['ok' => true];
    });

    // Capa do livro (opcional). POST recebe { imagem: "data:image/jpeg;base64,..." } (JPG ou PNG, até 2 MB).
    $rota('POST', '/livros/:id/capa', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        $atual = $db->query('SELECT nm_capa FROM tb_livro WHERE id_livro = ?', [$id]);
        if (!$atual) {
            throw erro(404, 'Livro não encontrado.');
        }
        $img = (string) ($c['body']['imagem'] ?? '');
        if (!preg_match('#^data:image/(?:jpeg|png);base64,([A-Za-z0-9+/=\s]+)$#', $img, $m)) {
            throw erro(400, 'Envie uma imagem JPG ou PNG.');
        }
        $bin = base64_decode(preg_replace('/\s+/', '', $m[1]), true);
        if ($bin === false || $bin === '') {
            throw erro(400, 'Imagem inválida.');
        }
        if (strlen($bin) > MAX_CAPA_BYTES) {
            throw erro(413, 'A imagem da capa pode ter no máximo 2 MB.');
        }
        // confere o conteúdo de verdade (não confia só no que o navegador disse)
        $info = @getimagesizefromstring($bin);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png'][$info['mime'] ?? ''] ?? null;
        if (!$info || !$ext || $info[0] > 6000 || $info[1] > 6000) {
            throw erro(400, 'O arquivo não é uma imagem JPG ou PNG válida.');
        }
        if (!is_dir(DIR_CAPAS) && !@mkdir(DIR_CAPAS, 0775, true) && !is_dir(DIR_CAPAS)) {
            throw erro(500, 'Não foi possível criar a pasta uploads/capas.');
        }
        $nome = $id . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
        if (@file_put_contents(DIR_CAPAS . '/' . $nome, $bin) === false) {
            throw erro(500, 'Não foi possível salvar a imagem da capa.');
        }
        $db->query('UPDATE tb_livro SET nm_capa = ? WHERE id_livro = ?', [$nome, $id]);
        apagarArquivoCapa($atual[0]['nm_capa']);
        return ['ok' => true, 'capa' => '/capas/' . $nome];
    });

    $rota('DELETE', '/livros/:id/capa', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        $atual = $db->query('SELECT nm_capa FROM tb_livro WHERE id_livro = ?', [$id]);
        if (!$atual) {
            throw erro(404, 'Livro não encontrado.');
        }
        $db->query('UPDATE tb_livro SET nm_capa = NULL WHERE id_livro = ?', [$id]);
        apagarArquivoCapa($atual[0]['nm_capa']);
        return ['ok' => true];
    });

    // ================= EMPRÉSTIMOS =================
    $rota('GET', '/emprestimos', function () use ($db) {
        return array_map('mapEmprestimo', $db->query(SELECT_EMPRESTIMO . ' WHERE e.dt_devolucao IS NULL ORDER BY e.dt_devolucao_prevista, e.id_emprestimo'));
    });

    $rota('POST', '/emprestimos', function ($c) use ($db) {
        $body = $c['body'];
        $rm = txt($body['rm'] ?? null);
        $tombo = (int) soDigitos($body['tombo'] ?? null);
        if ($rm === '' && (int) ($body['pessoaId'] ?? 0) <= 0) {
            throw erro(400, 'Informe o RM ou escolha a pessoa na lista (lupa), buscando pelo nome.');
        }
        if (!$tombo) {
            throw erro(400, 'Informe o tombo do livro.');
        }

        // previsão de devolução: a informada na tela ou, se vier vazia, hoje + prazo padrão
        $prevista = addDias(hoje(), PRAZO_DIAS);
        $informada = substr(txt($body['previsao'] ?? null), 0, 10);
        if ($informada !== '') {
            if (!dataIsoValida($informada)) {
                throw erro(400, 'Informe uma data de devolução válida.');
            }
            if (diffDias($informada, hoje()) < 0) {
                throw erro(400, 'A devolução prevista não pode ser anterior a hoje.');
            }
            $prevista = $informada;
        }

        return $db->tx(function ($q) use ($body, $tombo, $prevista) {
            $al = pessoaDoEmprestimo($q, $body);
            $lv = $q('SELECT id_livro, nm_livro, nm_status_livro FROM tb_livro WHERE cd_tombo = ?', [$tombo]);
            if (!$lv) {
                throw erro(404, 'Nenhum livro encontrado com esse tombo.');
            }
            if ($lv[0]['nm_status_livro'] !== 'Disponível') {
                throw erro(409, 'O livro "' . $lv[0]['nm_livro'] . '" não está disponível (' . $lv[0]['nm_status_livro'] . ').');
            }
            $ativos = $q('SELECT dt_devolucao_prevista FROM tb_emprestimo WHERE id_pessoa = ? AND dt_devolucao IS NULL', [$al[0]['id_pessoa']]);
            foreach ($ativos as $e) {
                if (diffDias((string) $e['dt_devolucao_prevista'], hoje()) < 0) {
                    throw erro(409, 'A pessoa está bloqueada: possui livro(s) em atraso.');
                }
            }
            if (count($ativos) >= MAX_EMPRESTIMOS_ATIVOS) {
                throw erro(409, 'A pessoa já possui ' . MAX_EMPRESTIMOS_ATIVOS . ' empréstimos ativos (limite).');
            }
            checarEspera($q, $al[0]['id_pessoa'], $lv[0]['id_livro']);
            $r = $q(
                'INSERT INTO tb_emprestimo (dt_emprestimo, dt_devolucao_prevista, id_pessoa, id_livro) VALUES (?, ?, ?, ?)',
                [agora(), $prevista, $al[0]['id_pessoa'], $lv[0]['id_livro']]
            );
            $q("UPDATE tb_livro SET nm_status_livro = 'Emprestado' WHERE id_livro = ?", [$lv[0]['id_livro']]);
            return ['ok' => true, 'id' => $r['insertId'], 'previsao' => $prevista];
        });
    });

    // Regras vigentes (a tela de Empréstimos usa para sugerir o prazo)
    $rota('GET', '/regras', fn() => [
        'prazoDias' => PRAZO_DIAS,
        'maxRenovacoes' => MAX_RENOVACOES,
        'esperaDias' => ESPERA_DIAS,
        'maxEmprestimosAtivos' => MAX_EMPRESTIMOS_ATIVOS,
    ]);

    // Editar um empréstimo em aberto (pessoa, livro e/ou previsão de devolução)
    $rota('PUT', '/emprestimos/:id', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        $body = $c['body'];
        $rm = txt($body['rm'] ?? null);
        $tombo = (int) soDigitos($body['tombo'] ?? null);
        $previsao = substr(txt($body['previsao'] ?? null), 0, 10);
        if ($rm === '' && (int) ($body['pessoaId'] ?? 0) <= 0) {
            throw erro(400, 'Informe o RM ou escolha a pessoa na lista (lupa), buscando pelo nome.');
        }
        if (!$tombo) {
            throw erro(400, 'Informe o tombo do livro.');
        }
        if (!dataIsoValida($previsao)) {
            throw erro(400, 'Informe uma data de devolução válida.');
        }

        return $db->tx(function ($q) use ($id, $body, $tombo, $previsao) {
            $ex = $q('SELECT id_emprestimo, id_pessoa, id_livro, dt_emprestimo, dt_devolucao FROM tb_emprestimo WHERE id_emprestimo = ?', [$id]);
            if (!$ex) {
                throw erro(404, 'Empréstimo não encontrado.');
            }
            if ($ex[0]['dt_devolucao']) {
                throw erro(409, 'Esse empréstimo já foi devolvido e não pode ser editado.');
            }
            if (diffDias($previsao, substr((string) $ex[0]['dt_emprestimo'], 0, 10)) < 0) {
                throw erro(400, 'A devolução prevista não pode ser anterior à data do empréstimo.');
            }

            $al = pessoaDoEmprestimo($q, $body);
            $lv = $q('SELECT id_livro, nm_livro, nm_status_livro FROM tb_livro WHERE cd_tombo = ?', [$tombo]);
            if (!$lv) {
                throw erro(404, 'Nenhum livro encontrado com esse tombo.');
            }

            $mudouPessoa = (int) $al[0]['id_pessoa'] !== (int) $ex[0]['id_pessoa'];
            $mudouLivro = (int) $lv[0]['id_livro'] !== (int) $ex[0]['id_livro'];

            // trocou de pessoa: vale a mesma regra de um empréstimo novo
            if ($mudouPessoa) {
                $outros = $q('SELECT dt_devolucao_prevista FROM tb_emprestimo WHERE id_pessoa = ? AND dt_devolucao IS NULL', [$al[0]['id_pessoa']]);
                foreach ($outros as $e) {
                    if (diffDias((string) $e['dt_devolucao_prevista'], hoje()) < 0) {
                        throw erro(409, 'A pessoa está bloqueada: possui livro(s) em atraso.');
                    }
                }
                if (count($outros) >= MAX_EMPRESTIMOS_ATIVOS) {
                    throw erro(409, 'A pessoa já possui ' . MAX_EMPRESTIMOS_ATIVOS . ' empréstimos ativos (limite).');
                }
            }

            if ($mudouPessoa || $mudouLivro) {
                checarEspera($q, $al[0]['id_pessoa'], $lv[0]['id_livro']);
            }

            // trocou de livro: o novo precisa estar disponível; o antigo volta para o acervo
            if ($mudouLivro) {
                if ($lv[0]['nm_status_livro'] !== 'Disponível') {
                    throw erro(409, 'O livro "' . $lv[0]['nm_livro'] . '" não está disponível (' . $lv[0]['nm_status_livro'] . ').');
                }
                $q("UPDATE tb_livro SET nm_status_livro = 'Disponível' WHERE id_livro = ? AND nm_status_livro = 'Emprestado'", [$ex[0]['id_livro']]);
                $q("UPDATE tb_livro SET nm_status_livro = 'Emprestado' WHERE id_livro = ?", [$lv[0]['id_livro']]);
            }

            $q('UPDATE tb_emprestimo SET id_pessoa = ?, id_livro = ?, dt_devolucao_prevista = ? WHERE id_emprestimo = ?', [
                $al[0]['id_pessoa'],
                $lv[0]['id_livro'],
                $previsao,
                $id,
            ]);
            return ['ok' => true, 'previsao' => $previsao];
        });
    });

    // Excluir um empréstimo em aberto (cadastrado por engano); o livro volta a ficar disponível
    $rota('DELETE', '/emprestimos/:id', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        return $db->tx(function ($q) use ($id) {
            $ex = $q('SELECT id_livro, dt_devolucao FROM tb_emprestimo WHERE id_emprestimo = ?', [$id]);
            if (!$ex) {
                throw erro(404, 'Empréstimo não encontrado.');
            }
            try {
                $q('DELETE FROM tb_notificacao_emprestimo WHERE id_emprestimo = ?', [$id]);
            } catch (PDOException $e) {
                // tabela de notificações ausente: nada a limpar
            }
            $q('DELETE FROM tb_emprestimo WHERE id_emprestimo = ?', [$id]);
            // empréstimo em aberto apagado: o livro volta ao acervo. Já devolvido (histórico): o livro não muda.
            if (!$ex[0]['dt_devolucao']) {
                $q("UPDATE tb_livro SET nm_status_livro = 'Disponível' WHERE id_livro = ? AND nm_status_livro = 'Emprestado'", [$ex[0]['id_livro']]);
            }
            return ['ok' => true];
        });
    });

    // Limpar o histórico geral: apaga só empréstimos JÁ DEVOLVIDOS (os em aberto continuam)
    $rota('POST', '/emprestimos/limpar-historico', function () use ($db) {
        return $db->tx(function ($q) {
            try {
                $q('DELETE FROM tb_notificacao_emprestimo WHERE id_emprestimo IN (SELECT id_emprestimo FROM tb_emprestimo WHERE dt_devolucao IS NOT NULL)');
            } catch (PDOException $e) {
                // tabela de notificações ausente: nada a limpar
            }
            $r = $q('DELETE FROM tb_emprestimo WHERE dt_devolucao IS NOT NULL');
            return ['ok' => true, 'removidos' => $r['affectedRows']];
        });
    });

    // ================= OCORRÊNCIAS (livros avariados / extraviados) =================
    // Painel: multa de atraso, livros fora de circulação e histórico das ocorrências (multas definidas pela biblioteca).
    $rota('GET', '/ocorrencias', function () use ($db) {
        $tipos = $db->query('SELECT nm_divida, vl_divida FROM tb_tipo_divida');
        $valor = function (string $nome) use ($tipos) {
            foreach ($tipos as $t) {
                if ($t['nm_divida'] === $nome) {
                    return (float) ($t['vl_divida'] ?: 0);
                }
            }
            return 0.0;
        };

        $livros = $db->query(
            "SELECT l.id_livro, l.cd_tombo, l.nm_livro, l.nm_status_livro, l.ds_status_livro, a.nm_autor
             FROM tb_livro l LEFT JOIN tb_autor a ON a.id_autor = l.id_autor
             WHERE l.nm_status_livro IN ('Avariado', 'Extraviado')
             ORDER BY l.nm_status_livro, l.cd_tombo"
        );
        $hist = $db->query(
            "SELECT e.id_emprestimo, e.dt_devolucao, e.ds_estado_livro, e.vl_total_devida, t.nm_divida,
                    p.nm_pessoa, p.id_geral, l.nm_livro, l.cd_tombo
             FROM tb_emprestimo e
             JOIN tb_pessoa p ON p.id_pessoa = e.id_pessoa
             JOIN tb_livro l ON l.id_livro = e.id_livro
             JOIN tb_tipo_divida t ON t.id_tipo_divida = e.id_tipo_divida
             WHERE e.dt_devolucao IS NOT NULL AND t.nm_divida IN ('Dano', 'Perda') AND e.fl_ocorrencia_oculta = 0
             ORDER BY e.dt_devolucao DESC, e.id_emprestimo DESC
             LIMIT 100"
        );
        $historico = array_map(function ($h) {
            $est = (string) ($h['ds_estado_livro'] ?? '');
            $roubo = str_starts_with($est, 'Extraviado (roubo)');
            return [
                'id' => (int) $h['id_emprestimo'],
                'data' => substr((string) $h['dt_devolucao'], 0, 10),
                'pessoa' => $h['nm_pessoa'],
                'rm' => $h['id_geral'],
                'livro' => $h['nm_livro'],
                'tombo' => (int) $h['cd_tombo'],
                'tipo' => $h['nm_divida'] === 'Dano' ? 'Avariado' : ($roubo ? 'Extraviado — roubo' : 'Extraviado — perda'),
                'detalhes' => preg_replace('/^Extraviado \((perda|roubo)\)( - )?/u', '', $est),
            ];
        }, $hist);

        $cont = fn(string $s) => count(array_filter($livros, fn($l) => $l['nm_status_livro'] === $s));
        return [
            'valores' => ['atraso' => $valor('Atraso'), 'dano' => $valor('Dano'), 'perda' => $valor('Perda')],
            'avariados' => $cont('Avariado'),
            'extraviados' => $cont('Extraviado'),
            'livros' => array_map(fn($l) => [
                'id' => (int) $l['id_livro'],
                'tombo' => (int) $l['cd_tombo'],
                'titulo' => $l['nm_livro'],
                'autor' => $l['nm_autor'] ?: '',
                'status' => $l['nm_status_livro'],
                'observacao' => $l['ds_status_livro'] ?: '',
            ], $livros),
            'historico' => $historico,
        ];
    });

    // A pessoa responsável pela biblioteca define a multa por dia de atraso (tabela tb_tipo_divida)
    $rota('PUT', '/ocorrencias/valores', function ($c) use ($db) {
        $b = $c['body'];
        $campos = [
            ['Atraso', 'multa por dia de atraso', $b['atraso'] ?? null],
            ['Dano', 'valor da multa por livro avariado', $b['dano'] ?? null],
            ['Perda', 'valor da multa por livro extraviado', $b['perda'] ?? null],
        ];
        $valores = [];
        foreach ($campos as [$nome, $rotulo, $bruto]) {
            $s = str_replace(',', '.', trim((string) ($bruto ?? '')));
            $v = $s === '' ? 0.0 : (is_numeric($s) ? (float) $s : NAN);
            if (is_nan($v) || is_infinite($v) || $v < 0 || $v > 9999.99) {
                throw erro(400, "Informe um $rotulo entre 0 e 9999,99.");
            }
            $valores[] = [$nome, round($v * 100) / 100];
        }
        return $db->tx(function ($q) use ($valores) {
            foreach ($valores as [$nome, $v]) {
                $existe = $q('SELECT id_tipo_divida FROM tb_tipo_divida WHERE nm_divida = ?', [$nome]);
                if ($existe) {
                    $q('UPDATE tb_tipo_divida SET vl_divida = ? WHERE nm_divida = ?', [$v, $nome]);
                } else {
                    $q('INSERT INTO tb_tipo_divida (nm_divida, vl_divida) VALUES (?, ?)', [$nome, $v]);
                }
            }
            return ['ok' => true];
        });
    });

    // Apagar do histórico de ocorrências (o empréstimo continua no histórico geral)
    $rota('POST', '/ocorrencias/historico/limpar', function () use ($db) {
        $r = $db->query(
            "UPDATE tb_emprestimo SET fl_ocorrencia_oculta = 1
             WHERE dt_devolucao IS NOT NULL AND fl_ocorrencia_oculta = 0
               AND id_tipo_divida IN (SELECT id_tipo_divida FROM tb_tipo_divida WHERE nm_divida IN ('Dano', 'Perda'))"
        );
        return ['ok' => true, 'removidos' => $r['affectedRows']];
    });

    $rota('DELETE', '/ocorrencias/historico/:id', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        $ex = $db->query('SELECT id_emprestimo FROM tb_emprestimo WHERE id_emprestimo = ? AND dt_devolucao IS NOT NULL', [$id]);
        if (!$ex) {
            throw erro(404, 'Ocorrência não encontrada.');
        }
        $db->query('UPDATE tb_emprestimo SET fl_ocorrencia_oculta = 1 WHERE id_emprestimo = ? AND dt_devolucao IS NOT NULL', [$id]);
        return ['ok' => true];
    });

    // Livro do acervo (sem empréstimo em aberto) achado avariado ou não encontrado
    $rota('POST', '/livros/:id/ocorrencia', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        $status = txt($c['body']['status'] ?? null);
        $motivo = txt($c['body']['motivo'] ?? null);
        if (!in_array($status, STATUS_COM_MOTIVO, true)) {
            throw erro(400, 'Escolha Avariado ou Extraviado.');
        }
        if ($motivo === '') {
            throw erro(400, 'Descreva o que aconteceu com o livro.');
        }
        return $db->tx(function ($q) use ($id, $status, $motivo) {
            $l = $q('SELECT id_livro, nm_livro, nm_status_livro FROM tb_livro WHERE id_livro = ?', [$id]);
            if (!$l) {
                throw erro(404, 'Livro não encontrado.');
            }
            if ($l[0]['nm_status_livro'] === 'Emprestado') {
                throw erro(409, 'Esse livro está emprestado. Registre a ocorrência pela devolução do empréstimo.');
            }
            $q('UPDATE tb_livro SET nm_status_livro = ?, ds_status_livro = ? WHERE id_livro = ?', [
                $status,
                mb_substr("$status em " . dataBR(hoje()) . " - $motivo", 0, 255, 'UTF-8'),
                $id,
            ]);
            return ['ok' => true];
        });
    });

    // Livro consertado, encontrado ou reposto pela pessoa: volta ao acervo como Disponível
    $rota('POST', '/livros/:id/restaurar', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        $nota = txt($c['body']['observacao'] ?? null);
        return $db->tx(function ($q) use ($id, $nota) {
            $l = $q('SELECT id_livro, nm_status_livro FROM tb_livro WHERE id_livro = ?', [$id]);
            if (!$l) {
                throw erro(404, 'Livro não encontrado.');
            }
            if (!in_array($l[0]['nm_status_livro'], STATUS_COM_MOTIVO, true)) {
                throw erro(409, 'Só livros Avariados ou Extraviados podem voltar ao acervo por aqui.');
            }
            $q('UPDATE tb_livro SET nm_status_livro = \'Disponível\', ds_status_livro = ? WHERE id_livro = ?', [
                mb_substr('Disponível novamente em ' . dataBR(hoje()) . ' (era ' . $l[0]['nm_status_livro'] . ')' . ($nota !== '' ? ' - ' . $nota : ''), 0, 255, 'UTF-8'),
                $id,
            ]);
            return ['ok' => true];
        });
    });

    $rota('POST', '/emprestimos/:id/devolver', fn($c) => devolver($db, (int) $c['params']['id'], $c['body']));

    // Renovação (usada apenas na tela de Devoluções)
    $rota('POST', '/emprestimos/:id/renovar', function ($c) use ($db) {
        $id = (int) $c['params']['id'];
        return $db->tx(function ($q) use ($id) {
            $e = $q('SELECT dt_devolucao, dt_devolucao_prevista, nr_renovacoes FROM tb_emprestimo WHERE id_emprestimo = ?', [$id]);
            if (!$e) {
                throw erro(404, 'Empréstimo não encontrado.');
            }
            if ($e[0]['dt_devolucao']) {
                throw erro(409, 'Esse empréstimo já foi devolvido.');
            }
            if (diffDias((string) $e[0]['dt_devolucao_prevista'], hoje()) < 0) {
                throw erro(409, 'Empréstimo em atraso não pode ser renovado. Faça a devolução.');
            }
            if ((int) $e[0]['nr_renovacoes'] >= MAX_RENOVACOES) {
                throw erro(409, 'Limite de ' . MAX_RENOVACOES . ' renovações atingido.');
            }
            $nova = addDias(substr((string) $e[0]['dt_devolucao_prevista'], 0, 10), PRAZO_DIAS);
            $q('UPDATE tb_emprestimo SET dt_devolucao_prevista = ?, nr_renovacoes = nr_renovacoes + 1 WHERE id_emprestimo = ?', [$nova, $id]);
            return ['ok' => true, 'previsao' => $nova];
        });
    });

    // ================= DEVOLUÇÕES =================
    $rota('GET', '/devolucoes', function () use ($db) {
        $todos = array_map('mapEmprestimo', $db->query(SELECT_EMPRESTIMO . ' ORDER BY e.dt_emprestimo DESC, e.id_emprestimo DESC'));
        $ativos = array_values(array_filter($todos, fn($e) => !$e['devolucao']));
        usort($ativos, fn($a, $b) => strcmp($a['previsao'], $b['previsao']));
        $porPessoa = [];
        foreach ($ativos as $e) {
            $porPessoa[$e['rm']] = ($porPessoa[$e['rm']] ?? 0) + 1;
        }
        return [
            'ativos' => array_map(fn($e) => $e + ['ativosDaPessoa' => $porPessoa[$e['rm']]], $ativos),
            'historico' => $todos,
            'maxRenovacoes' => MAX_RENOVACOES,
            'prazoDias' => PRAZO_DIAS,
        ];
    });

    // ================= BACKUP (JSON) =================
    // GET  /backup            -> baixa todos os dados do banco em um único JSON
    // POST /backup/restaurar  -> apaga os dados atuais e coloca no lugar os do arquivo de backup
    $rota('GET', '/backup', function () use ($db) {
        $tabelas = [];
        foreach (TABELAS_BACKUP as $t) {
            $tabelas[$t] = $db->query("SELECT * FROM $t");
        }
        return [
            'sistema' => 'ArquiBooks',
            'versao' => 1,
            'gerado_em' => agora(),
            'tabelas' => $tabelas,
        ];
    });

    $rota('POST', '/backup/restaurar', function ($c) use ($db) {
        $b = $c['body'];
        if (($b['sistema'] ?? null) !== 'ArquiBooks' || !is_array($b['tabelas'] ?? null)) {
            throw erro(400, 'Este arquivo não é um backup do ArquiBooks.');
        }
        $dados = $b['tabelas'];
        // precisa ter todas as tabelas (um arquivo incompleto apagaria dados sem repor)
        foreach (TABELAS_BACKUP as $t) {
            if (!isset($dados[$t]) || !is_array($dados[$t]) || ($dados[$t] && !array_is_list($dados[$t]))) {
                throw erro(400, "Backup incompleto ou corrompido (tabela $t).");
            }
        }
        // linhas idênticas repetidas no arquivo (ex.: copiadas duas vezes) entram uma vez só
        foreach (TABELAS_BACKUP as $t) {
            $unicas = [];
            foreach ($dados[$t] as $linha) {
                $unicas[json_encode($linha)] = $linha;
            }
            $dados[$t] = array_values($unicas);
        }
        // backups antigos têm a coluna cd_cpf (CPF não é mais usado): ela é ignorada
        $dados['tb_pessoa'] = array_map(function ($l) {
            if (is_array($l)) {
                unset($l['cd_cpf']);
            }
            return $l;
        }, $dados['tb_pessoa']);
        // confere as colunas de cada linha com as do banco (impede nome de coluna "inventado")
        $colunasDe = [];
        foreach (TABELAS_BACKUP as $t) {
            $st = $db->pdo->query("SELECT * FROM $t LIMIT 0");
            $nomes = [];
            for ($i = 0; $i < $st->columnCount(); $i++) {
                $nomes[] = $st->getColumnMeta($i)['name'];
            }
            $colunasDe[$t] = $nomes;
            foreach ($dados[$t] as $linha) {
                if (!is_array($linha) || !$linha) {
                    throw erro(400, "Backup corrompido (linha inválida em $t).");
                }
                foreach ($linha as $col => $val) {
                    if (!in_array($col, $nomes, true) || (!is_scalar($val) && $val !== null)) {
                        throw erro(400, "Backup incompatível com este banco (coluna \"$col\" em $t).");
                    }
                }
            }
        }

        try {
            $db->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        } catch (Throwable $e) {
            // outro banco que não o MySQL: segue só pela ordem das tabelas
        }
        try {
            $db->tx(function ($q) use ($dados) {
                foreach (array_reverse(TABELAS_BACKUP) as $t) {
                    $q("DELETE FROM $t");
                }
                foreach (TABELAS_BACKUP as $t) {
                    foreach ($dados[$t] as $linha) {
                        $cols = array_keys($linha);
                        $q(
                            "INSERT INTO $t (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')',
                            array_values($linha)
                        );
                    }
                }
                // sessões de usuários que não existem mais no backup
                $q('DELETE FROM tb_token WHERE id_usuario IS NOT NULL AND id_usuario NOT IN (SELECT id_usuario FROM tb_usuario)');
            });
        } finally {
            try {
                $db->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            } catch (Throwable $e) {
            }
        }
        $db->garantirBase();
        return ['ok' => true, 'registros' => array_sum(array_map('count', $dados))];
    });

    return $rotas;
}

// Trata uma requisição e devolve [status HTTP, dados]. $authorization = cabeçalho "Authorization".
function tratarRequisicao(Db $db, string $metodo, string $caminho, array $query, string $corpoBruto, string $authorization): array
{
    try {
        $rotas = montarRotas($db);
        $caminho = preg_replace('#^/api(?=/|$)#', '', $caminho) ?: '/';

        $achou = null;
        $params = [];
        $metodoExiste = false;
        foreach ($rotas as $r) {
            if (!preg_match($r['re'], $caminho, $m)) {
                continue;
            }
            $metodoExiste = true;
            if ($r['metodo'] !== $metodo) {
                continue;
            }
            $achou = $r;
            foreach ($r['nomes'] as $i => $nome) {
                $params[$nome] = rawurldecode($m[$i + 1]);
            }
            break;
        }
        if (!$achou) {
            return [$metodoExiste ? 405 : 404, ['erro' => $metodoExiste ? 'Método não permitido.' : 'Rota não encontrada.']];
        }

        $body = [];
        if ($metodo !== 'GET' && $metodo !== 'DELETE' && $corpoBruto !== '') {
            // o arquivo de backup pode ser bem maior que as demais requisições
            $limite = str_starts_with($caminho, '/backup/restaurar') ? 30000000 : (preg_match('#^/livros/\d+/capa$#', $caminho) ? 3500000 : 1000000);
            if (strlen($corpoBruto) > $limite) {
                throw erro(413, 'Requisição muito grande.');
            }
            $dec = json_decode($corpoBruto, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw erro(400, 'JSON inválido.');
            }
            $body = is_array($dec) ? $dec : [];
        }

        $ctx = ['params' => $params, 'query' => $query, 'body' => $body, 'token' => null, 'usuario' => null];
        if (!$achou['publica']) {
            $token = str_starts_with($authorization, 'Bearer ') ? trim(substr($authorization, 7)) : '';
            $u = $token !== ''
                ? $db->query(
                    'SELECT u.nm_login, p.nm_pessoa FROM tb_token t
                     JOIN tb_usuario u ON u.id_usuario = t.id_usuario
                     JOIN tb_pessoa p ON p.id_pessoa = u.id_pessoa
                     WHERE t.cd_token = ?',
                    [$token]
                )
                : [];
            if (!$u) {
                throw erro(401, 'Sessão expirada. Faça login novamente.');
            }
            $ctx['token'] = $token;
            $ctx['usuario'] = ['nome' => $u[0]['nm_pessoa'], 'email' => $u[0]['nm_login']];
        }

        try {
            $resultado = ($achou['fn'])($ctx);
        } catch (PDOException $e) {
            // tabela/coluna sumiu (ex.: o .sql foi rodado de novo com o site ligado): repara e tenta mais uma vez
            if (!in_array($e->errorInfo[0] ?? '', ['42S02', '42S22'], true)) {
                throw $e;
            }
            error_log('[ArquiBooks] ' . $e->getMessage() . ' - reparando o banco e tentando de novo...');
            $db->reparar();
            $resultado = ($achou['fn'])($ctx);
        }
        return [200, $resultado];
    } catch (HttpError $e) {
        return [$e->status, ['erro' => $e->getMessage()]];
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) === 1062) {
            return [409, ['erro' => 'Registro duplicado.']];
        }
        error_log('[ArquiBooks] Erro no banco: ' . $e->getMessage());
        return [500, ['erro' => 'Erro interno no servidor. (' . ($e->errorInfo[0] ?? 'SQL') . ': ' . $e->getMessage() . ')']];
    } catch (Throwable $e) {
        error_log('[ArquiBooks] Erro na API: ' . $e);
        return [500, ['erro' => 'Erro interno no servidor.']];
    }
}
