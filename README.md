# PHP FTP Client

A dependency-free FTP / FTPS client wrapper for PHP — connect, log in, upload and download single files or whole directories, list directories with parsed Unix-style details, and manage remote files, with exceptions instead of silent `false` returns.

## Requirements

- PHP 7.4+
- `ext-ftp` (`php -m | grep ftp`)

## Installation

Copy `src/FtpClient.php` into your project (or use it with Composer's classmap / PSR-4 autoloading — the namespace is `Azanumer\FtpClient`).

## Usage

```php
require 'src/FtpClient.php';

use Azanumer\FtpClient\FtpClient;

// FTPS, passive mode, 30s timeout.
$ftp = new FtpClient('ftp.example.com', 21, 30, true);
$ftp->connect()->login('deploy', 'secret');
$ftp->setPassive(true);

// Upload a whole build directory (creates remote folders as needed).
$uploaded = $ftp->uploadDir(__DIR__ . '/build', '/public_html');
echo "Uploaded $uploaded files\n";

// List with sizes and dates.
foreach ($ftp->listDetailed('/public_html') as $entry) {
    printf("%s %d bytes — %s\n", $entry['name'], $entry['size'], $entry['modified']);
}

$ftp->close();
```

Or in one call with a config array:

```php
$ftp = FtpClient::create([
    'host'     => 'ftp.example.com',
    'username' => 'deploy',
    'password' => 'secret',
    'ssl'      => true,
    'passive'  => true,
]);
```

## API

| Method | What it does |
|---|---|
| `__construct($host, $port = 21, $timeout = 90, $ssl = false)` | Configure the connection (does not connect yet). |
| `connect()` | Open the connection. Throws on failure. |
| `login($user, $pass)` | Log in. Throws on bad credentials. |
| `create(array $config)` | Static factory: connect + login + optional passive mode. |
| `setPassive(bool)` | Toggle passive mode (recommended behind NAT/firewalls). |
| `pwd()` / `chdir($dir)` | Current directory / change directory. |
| `mkdir($dir, $recursive = false)` | Create a directory, optionally with parents. |
| `rmdir($dir)` / `delete($file)` / `rename($old, $new)` | Remove / delete / rename. |
| `fileSize($path)` | Size in bytes, or `-1` when the server can't report it. |
| `isDir($path)` / `exists($path)` | Directory / existence checks. |
| `listNames($dir = '.')` | Plain list of names. |
| `listDetailed($dir = '.')` | Parsed entries: `name`, `type` (file/dir/link), `permissions`, `size`, `modified`, `raw`. |
| `upload($local, $remote, $overwrite = false)` | Upload one file in binary mode. |
| `download($remote, $local)` | Download one file (creates the local directory). |
| `uploadDir($localDir, $remoteDir, $includeHidden = false)` | Recursive upload; returns files uploaded. |
| `downloadDir($remoteDir, $localDir)` | Recursive download; returns files downloaded. |
| `close()` | Close the connection (also automatic on destruct). |

Every method throws `FtpClientException` (extends `RuntimeException`) on failure — wrap calls in `try/catch` instead of checking return values.

## Example

See [`examples/ftp-example.php`](examples/ftp-example.php) — a round-trip demo (list, upload, download back, delete) driven by environment variables so no credentials are committed:

```bash
FTP_HOST=ftp.example.com FTP_USER=deploy FTP_PASS=secret FTP_SSL=1 php examples/ftp-example.php
```

## Notes

- All transfers use `FTP_BINARY`, so images, zips and text files all arrive intact.
- `upload()` refuses to overwrite an existing remote file unless you pass `$overwrite = true` — `uploadDir()` always overwrites, since a deploy should replace old files.
- `listDetailed()` parses the common Unix `ls -l` format most FTP servers return; if your server speaks a different listing dialect it falls back to skipping unparseable lines rather than crashing.

## License

MIT — see [LICENSE](LICENSE).
