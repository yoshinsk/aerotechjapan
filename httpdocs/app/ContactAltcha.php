<?php
/**
 * httpdocs/app/ContactAltcha.php
 * 問い合わせ用のALTCHAチャレンジを発行し、同じセッションで一度だけ受け付けます。
 */
declare(strict_types=1);

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\VerifySolutionOptions;

// Composerを使わないCMSのため、同梱した公式PHPライブラリだけを読み込みます。
spl_autoload_register(static function (string $class): void {
    $prefix = 'AltchaOrg\\Altcha\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/altcha/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

final class ContactAltcha
{
    /** タブごとに独立した署名鍵を生成し、直近8件だけサーバー側に保持します。 */
    public static function issue(): string
    {
        $secret = bin2hex(random_bytes(32));
        $challenge = (new Altcha($secret))->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2(),
            cost: 5000,
            counter: random_int(1000, 2000),
            expiresAt: time() + 600,
        ));
        $keys = $_SESSION['contact_altcha'] ?? [];
        $keys[$challenge->signature] = $secret;
        $_SESSION['contact_altcha'] = array_slice($keys, -8, null, true);
        return $challenge->toJson();
    }

    /** セッションのロック中に鍵を取り出して削除し、並行送信でも再利用を防ぎます。 */
    public static function verify(mixed $payload): bool
    {
        if (!is_string($payload) || $payload === '' || strlen($payload) > 8192) {
            return false;
        }
        try {
            $options = new VerifySolutionOptions($payload, new Pbkdf2());
            $signature = $options->payload->challenge->signature;
            $secret = $_SESSION['contact_altcha'][$signature] ?? null;
            if ($secret === null) {
                return false;
            }
            unset($_SESSION['contact_altcha'][$signature]);
            return (new Altcha($secret))->verifySolution($options)->verified;
        } catch (InvalidArgumentException | TypeError | ValueError $e) {
            // 不正な形式の投稿は認証失敗として扱います。
            return false;
        }
    }
}
