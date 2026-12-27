<?php

namespace ArquiBooks\Services;

/**
 * Serviço simples de envio de e-mails (SMTP via socket ou fallback local para desenvolvimento).
 */
final class EmailService
{
    private string $host;
    private int $port;
    private string $user;
    private string $pass;
    private string $from;
    private string $fromName;

    public function __construct()
    {
        $env = $this->carregarEnv();
        $pega = fn(string $k, string $padrao = '') => (isset($env[$k]) && $env[$k] !== '')
            ? trim((string) $env[$k])
            : ((string) (getenv($k) ?: $padrao));

        $this->host = $pega('MAIL_HOST');
        $this->port = (int) $pega('MAIL_PORT', '587');
        $this->user = $pega('MAIL_USER');
        $this->pass = $pega('MAIL_PASS');
        $this->from = $pega('MAIL_FROM', $this->user !== '' ? $this->user : 'biblioteca@arquibooks.local');
        $this->fromName = $pega('MAIL_FROM_NAME', 'ArquiBooks Biblioteca');
    }

    /**
     * Envia um e-mail. Retorna ['ok' => bool, 'modo' => 'smtp'|'mail'|'simulado', 'erro' => ?string].
     */
    public function enviar(string $para, string $nomePara, string $assunto, string $corpoTexto): array
    {
        if ($this->host !== '') {
            return $this->enviarSmtp($para, $nomePara, $assunto, $corpoTexto);
        }

        // Em ambiente local (XAMPP sem SMTP configurado), registra em log para não bloquear o fluxo
        $this->registrarLogLocal($para, $nomePara, $assunto, $corpoTexto);
        return ['ok' => true, 'modo' => 'simulado', 'erro' => null];
    }

    private function enviarSmtp(string $para, string $nomePara, string $assunto, string $corpoTexto): array
    {
        $timeout = 10;
        $protocolo = $this->port === 465 ? 'ssl://' : '';
        $fp = @stream_socket_client(
            $protocolo . $this->host . ':' . $this->port,
            $errno,
            $errstr,
            $timeout
        );

        if (!$fp) {
            return ['ok' => false, 'modo' => 'smtp', 'erro' => "Falha ao conectar SMTP: $errstr ($errno)"];
        }

        try {
            $ler = function () use ($fp): string {
                $resp = '';
                while ($line = fgets($fp, 515)) {
                    $resp .= $line;
                    if (substr($line, 3, 1) === ' ') {
                        break;
                    }
                }
                return $resp;
            };

            $cmd = function (string $comando, array $codigosEsperados) use ($fp, $ler): string {
                fwrite($fp, $comando . "\r\n");
                $resp = $ler();
                $codigo = (int) substr($resp, 0, 3);
                if (!in_array($codigo, $codigosEsperados, true)) {
                    throw new \RuntimeException("Erro SMTP ($comando): $resp");
                }
                return $resp;
            };

            $ler(); // banner inicial 220
            $cmd('EHLO localhost', [250]);

            if ($this->port === 587) {
                $cmd('STARTTLS', [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('Falha ao iniciar TLS.');
                }
                $cmd('EHLO localhost', [250]);
            }

            if ($this->user !== '') {
                $cmd('AUTH LOGIN', [334]);
                $cmd(base64_encode($this->user), [334]);
                $cmd(base64_encode($this->pass), [235]);
            }

            $cmd("MAIL FROM:<{$this->from}>", [250]);
            $cmd("RCPT TO:<{$para}>", [250, 251]);
            $cmd('DATA', [354]);

            $codificarNome = static function (string $nome): string {
                $limpo = str_replace(["\r", "\n"], '', $nome);
                return '=?UTF-8?B?' . base64_encode($limpo) . '?=';
            };
            $assuntoCod = $codificarNome($assunto);
            $headers = [
                'From: ' . $codificarNome($this->fromName) . " <{$this->from}>",
                'To: ' . $codificarNome($nomePara) . " <{$para}>",
                "Subject: {$assuntoCod}",
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];

            $corpoNormalizado = str_replace(["\r\n", "\r"], "\n", $corpoTexto);
            $corpoSmtp = str_replace("\n", "\r\n", $corpoNormalizado);
            $corpoSmtp = preg_replace('/^\./m', '..', $corpoSmtp) ?? $corpoSmtp;

            $mensagem = implode("\r\n", $headers) . "\r\n\r\n" . $corpoSmtp . "\r\n.";
            $cmd($mensagem, [250]);
            $cmd('QUIT', [221]);

            return ['ok' => true, 'modo' => 'smtp', 'erro' => null];
        } catch (\Throwable $e) {
            error_log('[ArquiBooks SMTP] ' . $e->getMessage());
            return ['ok' => false, 'modo' => 'smtp', 'erro' => $e->getMessage()];
        } finally {
            fclose($fp);
        }
    }

    private function registrarLogLocal(string $para, string $nomePara, string $assunto, string $corpoTexto): void
    {
        $dir = dirname(__DIR__, 2) . '/uploads';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $linha = sprintf(
            "[%s] PARA: %s <%s> | ASSUNTO: %s\n%s\n%s\n",
            date('Y-m-d H:i:s'),
            $nomePara,
            $para,
            $assunto,
            $corpoTexto,
            str_repeat('-', 60)
        );
        @file_put_contents($dir . '/emails_log.txt', $linha, FILE_APPEND);
    }

    private function carregarEnv(): array
    {
        $caminho = dirname(__DIR__, 2) . '/.env';
        if (!is_file($caminho)) {
            return [];
        }
        $linhas = @file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($linhas)) {
            return [];
        }
        $env = [];
        foreach ($linhas as $linha) {
            $linha = trim($linha);
            if ($linha === '' || $linha[0] === '#' || $linha[0] === ';') {
                continue;
            }
            $pos = strpos($linha, '=');
            if ($pos === false) {
                continue;
            }
            $chave = trim(substr($linha, 0, $pos));
            $valor = trim(substr($linha, $pos + 1));
            if (strlen($valor) >= 2 && (
                ($valor[0] === '"' && $valor[strlen($valor) - 1] === '"') ||
                ($valor[0] === "'" && $valor[strlen($valor) - 1] === "'")
            )) {
                $valor = substr($valor, 1, -1);
            }
            if ($chave !== '') {
                $env[$chave] = $valor;
            }
        }
        return $env;
    }
}
