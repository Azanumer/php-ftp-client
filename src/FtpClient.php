<?php
/**
 * FtpClient — dependency-free FTP / FTPS client wrapper.
 *
 * A thin, exception-based wrapper around PHP's ftp_* functions: connect, login,
 * upload/download (single files and whole directories), directory listing with
 * parsed Unix-style details, and create/delete/rename helpers. Every failure
 * throws FtpClientException with a readable message instead of returning false.
 *
 * Requires the FTP extension (ext-ftp). PHP 7.4+.
 *
 * Example:
 *   $ftp = new FtpClient('ftp.example.com', 21, 30, true); // FTPS
 *   $ftp->login('user', 'pass');
 *   $ftp->uploadDir(__DIR__ . '/build', '/public_html');
 *   $ftp->close();
 */

declare(strict_types=1);

namespace Azanumer\FtpClient;

class FtpClientException extends \RuntimeException
{
}

class FtpClient
{
    /** @var resource|false FTP connection handle. */
    private $connection = false;

    /** @var string */
    private $host;

    /** @var int */
    private $port;

    /** @var int */
    private $timeout;

    /** @var bool */
    private $ssl;

    /** @var bool */
    private $connected = false;

    /**
     * @param string $host    FTP host (no scheme, e.g. "ftp.example.com").
     * @param int    $port    FTP port, default 21.
     * @param int    $timeout Connection timeout in seconds, default 90.
     * @param bool   $ssl     true for explicit FTPS (ftp_ssl_connect), default false.
     */
    public function __construct(string $host, int $port = 21, int $timeout = 90, bool $ssl = false)
    {
        $this->host    = $host;
        $this->port    = $port;
        $this->timeout = $timeout;
        $this->ssl     = $ssl;
    }

    /**
     * Open the connection. Throws FtpClientException on failure.
     *
     * @return $this
     */
    public function connect(): self
    {
        if ($this->connected) {
            return $this;
        }

        $connection = $this->ssl
            ? @ftp_ssl_connect($this->host, $this->port, $this->timeout)
            : @ftp_connect($this->host, $this->port, $this->timeout);

        if ($connection === false) {
            throw new FtpClientException(
                sprintf('Could not connect to %s:%d%s', $this->host, $this->port, $this->ssl ? ' (FTPS)' : '')
            );
        }

        $this->connection = $connection;
        $this->connected  = true;

        return $this;
    }

    /**
     * Log in. Throws FtpClientException on bad credentials.
     *
     * @return $this
     */
    public function login(string $username, string $password): self
    {
        $this->requireConnection();

        if (!@ftp_login($this->connection, $username, $password)) {
            throw new FtpClientException(sprintf('Login failed for user "%s" on %s', $username, $this->host));
        }

        return $this;
    }

    /**
     * Convenience factory: connect + login in one call.
     *
     * @param array $config host, port, timeout, ssl, username, password keys.
     */
    public static function create(array $config): self
    {
        $client = new self(
            $config['host'],
            isset($config['port']) ? (int) $config['port'] : 21,
            isset($config['timeout']) ? (int) $config['timeout'] : 90,
            !empty($config['ssl'])
        );

        $client->connect()->login($config['username'], $config['password']);

        if (!empty($config['passive'])) {
            $client->setPassive(true);
        }

        return $client;
    }

    /**
     * Enable or disable passive mode (recommended behind NAT/firewalls).
     */
    public function setPassive(bool $passive): self
    {
        $this->requireConnection();

        if (!@ftp_pasv($this->connection, $passive)) {
            throw new FtpClientException('Could not switch passive mode ' . ($passive ? 'on' : 'off'));
        }

        return $this;
    }

    /**
     * Current working directory on the server.
     */
    public function pwd(): string
    {
        $this->requireConnection();

        $dir = @ftp_pwd($this->connection);

        if ($dir === false) {
            throw new FtpClientException('Could not read the current directory');
        }

        return $dir;
    }

    /**
     * Change directory. Throws on failure.
     *
     * @return $this
     */
    public function chdir(string $directory): self
    {
        $this->requireConnection();

        if (!@ftp_chdir($this->connection, $directory)) {
            throw new FtpClientException(sprintf('Could not change directory to "%s"', $directory));
        }

        return $this;
    }

    /**
     * Create a directory. With $recursive, missing parents are created too.
     *
     * @return $this
     */
    public function mkdir(string $directory, bool $recursive = false): self
    {
        $this->requireConnection();

        if ($recursive) {
            $parts   = array_filter(explode('/', trim($directory, '/')), 'strlen');
            $current = (strpos($directory, '/') === 0) ? '/' : '';
            foreach ($parts as $part) {
                $current = rtrim($current, '/') . '/' . $part;
                if (!$this->isDir($current)) {
                    if (@ftp_mkdir($this->connection, $current) === false) {
                        throw new FtpClientException(sprintf('Could not create directory "%s"', $current));
                    }
                }
            }

            return $this;
        }

        if (@ftp_mkdir($this->connection, $directory) === false) {
            throw new FtpClientException(sprintf('Could not create directory "%s"', $directory));
        }

        return $this;
    }

    /**
     * Remove an (empty) directory.
     *
     * @return $this
     */
    public function rmdir(string $directory): self
    {
        $this->requireConnection();

        if (!@ftp_rmdir($this->connection, $directory)) {
            throw new FtpClientException(sprintf('Could not remove directory "%s" (it may not be empty)', $directory));
        }

        return $this;
    }

    /**
     * Delete a file.
     *
     * @return $this
     */
    public function delete(string $remotePath): self
    {
        $this->requireConnection();

        if (!@ftp_delete($this->connection, $remotePath)) {
            throw new FtpClientException(sprintf('Could not delete file "%s"', $remotePath));
        }

        return $this;
    }

    /**
     * Rename / move a file or directory.
     *
     * @return $this
     */
    public function rename(string $oldName, string $newName): self
    {
        $this->requireConnection();

        if (!@ftp_rename($this->connection, $oldName, $newName)) {
            throw new FtpClientException(sprintf('Could not rename "%s" to "%s"', $oldName, $newName));
        }

        return $this;
    }

    /**
     * File size in bytes, or -1 when the server cannot report it.
     */
    public function fileSize(string $remotePath): int
    {
        $this->requireConnection();

        $size = @ftp_size($this->connection, $remotePath);

        return ($size === false) ? -1 : (int) $size;
    }

    /**
     * True when the path exists and is a directory.
     */
    public function isDir(string $remotePath): bool
    {
        $this->requireConnection();

        $current = @ftp_pwd($this->connection);
        if (@ftp_chdir($this->connection, $remotePath)) {
            @ftp_chdir($this->connection, (string) $current);

            return true;
        }

        return false;
    }

    /**
     * True when the path exists and is a file.
     */
    public function exists(string $remotePath): bool
    {
        $this->requireConnection();

        return $this->fileSize($remotePath) !== -1 || $this->isDir($remotePath);
    }

    /**
     * Plain list of names in a directory (files + directories).
     *
     * @return string[]
     */
    public function listNames(string $directory = '.'): array
    {
        $this->requireConnection();

        $list = @ftp_nlist($this->connection, $directory);

        if ($list === false) {
            throw new FtpClientException(sprintf('Could not list directory "%s"', $directory));
        }

        return $list;
    }

    /**
     * Detailed Unix-style listing, parsed into associative arrays:
     * ['name', 'type' (file|dir|link), 'permissions', 'size', 'modified', 'raw'].
     * Entries '.' and '..' are skipped. 'modified' is a best-effort date string
     * (time for recent files, year for older ones) as the server reports it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listDetailed(string $directory = '.'): array
    {
        $this->requireConnection();

        $raw = @ftp_rawlist($this->connection, $directory);

        if ($raw === false) {
            throw new FtpClientException(sprintf('Could not list directory "%s"', $directory));
        }

        $entries = [];
        foreach ($raw as $line) {
            // drwxr-xr-x  2 user group  4096 Nov 20 10:15 dirname
            // -rw-r--r--  1 user group  1234 Nov 20 09:00 file.txt
            if (!preg_match('/^([d\-l])([rwx\-]{9})\s+\d+\s+\S+\s+\S+\s+(\d+)\s+(\w{3}\s+\d+\s+[\d:]+)\s+(.+)$/', $line, $m)) {
                continue;
            }

            $name = $m[5];
            if ($name === '.' || $name === '..') {
                continue;
            }

            $entries[] = [
                'name'        => $name,
                'type'        => $m[1] === 'd' ? 'dir' : ($m[1] === 'l' ? 'link' : 'file'),
                'permissions' => $m[2],
                'size'        => (int) $m[3],
                'modified'    => $m[4],
                'raw'         => $line,
            ];
        }

        return $entries;
    }

    /**
     * Upload a local file in binary mode. Throws on any failure.
     *
     * @return $this
     */
    public function upload(string $localPath, string $remotePath, bool $overwrite = false): self
    {
        $this->requireConnection();

        if (!is_file($localPath) || !is_readable($localPath)) {
            throw new FtpClientException(sprintf('Local file is not readable: "%s"', $localPath));
        }

        if (!$overwrite && $this->fileSize($remotePath) !== -1) {
            throw new FtpClientException(sprintf('Remote file already exists: "%s" (pass $overwrite = true to replace it)', $remotePath));
        }

        if (!@ftp_put($this->connection, $remotePath, $localPath, FTP_BINARY)) {
            throw new FtpClientException(sprintf('Upload failed: "%s" -> "%s"', $localPath, $remotePath));
        }

        return $this;
    }

    /**
     * Download a remote file in binary mode. Creates the local directory if needed.
     *
     * @return $this
     */
    public function download(string $remotePath, string $localPath): self
    {
        $this->requireConnection();

        $dir = dirname($localPath);
        if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
            if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new FtpClientException(sprintf('Could not create local directory "%s"', $dir));
            }
        }

        if (!@ftp_get($this->connection, $localPath, $remotePath, FTP_BINARY)) {
            throw new FtpClientException(sprintf('Download failed: "%s" -> "%s"', $remotePath, $localPath));
        }

        return $this;
    }

    /**
     * Recursively upload a local directory (creating remote directories as needed).
     * Hidden files are skipped unless $includeHidden is true. Returns the number
     * of files uploaded.
     */
    public function uploadDir(string $localDir, string $remoteDir, bool $includeHidden = false): int
    {
        $this->requireConnection();

        if (!is_dir($localDir)) {
            throw new FtpClientException(sprintf('Local directory does not exist: "%s"', $localDir));
        }

        if (!$this->isDir($remoteDir)) {
            $this->mkdir($remoteDir, true);
        }

        $uploaded = 0;
        foreach (scandir($localDir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (!$includeHidden && $entry[0] === '.') {
                continue;
            }

            $localPath  = rtrim($localDir, '/') . '/' . $entry;
            $remotePath = rtrim($remoteDir, '/') . '/' . $entry;

            if (is_dir($localPath)) {
                $uploaded += $this->uploadDir($localPath, $remotePath, $includeHidden);
            } else {
                $this->upload($localPath, $remotePath, true);
                $uploaded++;
            }
        }

        return $uploaded;
    }

    /**
     * Recursively download a remote directory. Returns the number of files downloaded.
     */
    public function downloadDir(string $remoteDir, string $localDir): int
    {
        $this->requireConnection();

        if (!is_dir($localDir) && !mkdir($localDir, 0755, true) && !is_dir($localDir)) {
            throw new FtpClientException(sprintf('Could not create local directory "%s"', $localDir));
        }

        $downloaded = 0;
        foreach ($this->listDetailed($remoteDir) as $entry) {
            $remotePath = rtrim($remoteDir, '/') . '/' . $entry['name'];
            $localPath  = rtrim($localDir, '/') . '/' . $entry['name'];

            if ($entry['type'] === 'dir') {
                $downloaded += $this->downloadDir($remotePath, $localPath);
            } elseif ($entry['type'] === 'file') {
                $this->download($remotePath, $localPath);
                $downloaded++;
            }
        }

        return $downloaded;
    }

    /**
     * Close the connection (safe to call twice; also called by __destruct).
     */
    public function close(): void
    {
        if ($this->connected && $this->connection !== false) {
            @ftp_close($this->connection);
        }

        $this->connection = false;
        $this->connected  = false;
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @throws FtpClientException when not connected yet.
     */
    private function requireConnection(): void
    {
        if (!$this->connected || $this->connection === false) {
            throw new FtpClientException('Not connected — call connect() first');
        }
    }
}
