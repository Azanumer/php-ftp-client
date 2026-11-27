<?php
/**
 * ftp-example.php — FtpClient demo.
 *
 * Credentials come from environment variables so nothing secret is committed:
 *   FTP_HOST=ftp.example.com FTP_USER=deploy FTP_PASS=secret FTP_SSL=1 php ftp-example.php
 *
 * Requires ext-ftp. PHP 7.4+.
 */

declare(strict_types=1);

require __DIR__ . '/../src/FtpClient.php';

use Azanumer\FtpClient\FtpClient;

$host     = getenv('FTP_HOST') ?: '';
$username = getenv('FTP_USER') ?: '';
$password = getenv('FTP_PASS') ?: '';

if ($host === '' || $username === '' || $password === '') {
    fwrite(STDERR, "Usage: FTP_HOST=ftp.example.com FTP_USER=deploy FTP_PASS=secret [FTP_SSL=1] php ftp-example.php\n");
    exit(1);
}

$ftp = FtpClient::create([
    'host'     => $host,
    'username' => $username,
    'password' => $password,
    'ssl'      => getenv('FTP_SSL') === '1',
    'passive'  => true,
]);

echo 'Connected. Working directory: ' . $ftp->pwd() . PHP_EOL;

// 1. List the current directory with sizes.
foreach ($ftp->listDetailed() as $entry) {
    printf(
        "%-4s %10d  %s  %s\n",
        $entry['type'],
        $entry['size'],
        $entry['modified'],
        $entry['name']
    );
}

// 2. Upload this example file itself, then download it back to prove the round trip.
$ftp->upload(__FILE__, 'ftp-example-upload.php', true);
echo 'Uploaded ftp-example-upload.php (' . $ftp->fileSize('ftp-example-upload.php') . " bytes)\n";

$ftp->download('ftp-example-upload.php', __DIR__ . '/downloaded-back.php');
echo "Downloaded back to downloaded-back.php\n";

// 3. Clean up the remote copy, then close.
$ftp->delete('ftp-example-upload.php');
$ftp->close();

echo "Done.\n";
