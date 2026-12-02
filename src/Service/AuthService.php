<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ApiException;
use App\Repository\AuthRepository;
use PDOException;

final class AuthService
{
    private static ?string $dummyPasswordHash = null;

    public function __construct(
        private readonly AuthRepository $users,
        private readonly AuthRateLimiter $rateLimiter,
        private readonly ?string $googleClientId
    ) {
    }

    public function googleClientId(): ?string
    {
        return $this->googleClientId;
    }

    public function register(array $input, string $ip): array
    {
        $this->assertFields($input, ['display_name', 'email', 'password']);
        $emailInput = $input['email'] ?? '';
        $identifier = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
        $this->rateLimiter->assertAllowed('register', $ip, $identifier);

        $email = $this->email($emailInput);
        $displayName = $this->text($input['display_name'] ?? null, 'nome', 120);
        $password = $this->password($input['password'] ?? null);

        try {
            $id = $this->users->createPasswordUser(
                $email,
                $displayName,
                password_hash($password, PASSWORD_DEFAULT)
            );
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new ApiException(
                    409,
                    'Já existe uma conta com este e-mail.',
                    'email_already_registered'
                );
            }
            throw $exception;
        }

        return $this->publicUser($id);
    }

    public function login(array $input, string $ip): array
    {
        $this->assertFields($input, ['email', 'password']);
        $emailInput = $input['email'] ?? '';
        $identifier = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
        $this->rateLimiter->assertAllowed('login', $ip, $identifier);

        $email = $this->email($emailInput, false);
        $password = $input['password'] ?? null;
        if (!is_string($password) || strlen($password) > 72) {
            $password = '';
        }

        $user = $email === null ? null : $this->users->findByEmail($email);
        $passwordHash = is_array($user) && is_string($user['password_hash'])
            ? $user['password_hash']
            : (self::$dummyPasswordHash ??= password_hash('unusable-login-password', PASSWORD_DEFAULT));
        $passwordIsValid = password_verify($password, $passwordHash);

        if ($user === null || !$passwordIsValid || $user['password_hash'] === null) {
            throw new ApiException(401, 'E-mail ou senha inválidos.', 'invalid_credentials');
        }

        return $this->publicUser((int) $user['id']);
    }

    public function googleLogin(array $input, string $ip, string $expectedNonce): array
    {
        if ($this->googleClientId === null) {
            throw new ApiException(
                503,
                'O login com Google ainda não está configurado.',
                'google_login_unavailable'
            );
        }

        $this->assertFields($input, ['credential']);
        $credential = $input['credential'] ?? null;
        if (!is_string($credential) || $credential === '' || strlen($credential) > 8192) {
            throw new ApiException(422, 'Credencial Google inválida.', 'validation_error');
        }
        $this->rateLimiter->assertAllowed('google', $ip, hash('sha256', $credential));

        try {
            $payload = (new \Google\Auth\AccessToken())->verify(
                $credential,
                ['audience' => $this->googleClientId]
            );
        } catch (\RuntimeException $exception) {
            error_log('Google ID token verification is unavailable: ' . $exception->getMessage());
            throw new ApiException(
                503,
                'Não foi possível validar a conta Google neste momento.',
                'google_verification_unavailable'
            );
        }
        if (!is_array($payload)
            || !isset($payload['sub'], $payload['email'])
            || !is_string($payload['sub'])
            || !is_string($payload['email'])
            || !isset($payload['nonce'])
            || !is_string($payload['nonce'])
            || !hash_equals($expectedNonce, $payload['nonce'])
            || ($payload['email_verified'] ?? false) !== true) {
            throw new ApiException(401, 'Não foi possível validar a conta Google.', 'invalid_google_token');
        }

        $existing = $this->users->findByGoogleSub($payload['sub']);
        if ($existing !== null) {
            return $this->publicUser((int) $existing['id']);
        }

        $email = $this->email($payload['email']);
        if ($this->users->findByEmail($email) !== null) {
            throw new ApiException(
                409,
                'Este e-mail já possui uma conta. Entre com o método de acesso original.',
                'email_already_registered'
            );
        }

        $name = $payload['name'] ?? '';
        $displayName = is_string($name) && trim($name) !== ''
            ? $this->text($name, 'nome', 120)
            : substr($email, 0, (int) strpos($email, '@'));

        try {
            $id = $this->users->createGoogleUser($email, $displayName, $payload['sub']);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new ApiException(
                    409,
                    'Não foi possível criar esta conta Google. Tente entrar novamente.',
                    'google_account_conflict'
                );
            }
            throw $exception;
        }

        return $this->publicUser($id);
    }

    public function user(int $id): array
    {
        return $this->publicUser($id);
    }

    private function publicUser(int $id): array
    {
        return $this->users->findPublicById($id)
            ?? throw new ApiException(401, 'Sessão inválida.', 'unauthenticated');
    }

    private function email(mixed $value, bool $required = true): ?string
    {
        if (!is_string($value)) {
            if ($required) {
                throw new ApiException(422, 'Informe um e-mail válido.', 'validation_error');
            }
            return null;
        }

        $email = strtolower(trim($value));
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            if ($required) {
                throw new ApiException(422, 'Informe um e-mail válido.', 'validation_error');
            }
            return null;
        }

        return $email;
    }

    private function password(mixed $value): string
    {
        if (!is_string($value)
            || preg_match_all('/./us', $value) < 12
            || strlen($value) > 72) {
            throw new ApiException(
                422,
                'A senha deve ter pelo menos 12 caracteres e no máximo 72 bytes.',
                'validation_error'
            );
        }

        return $value;
    }

    private function text(mixed $value, string $label, int $maximum): string
    {
        if (!is_string($value)) {
            throw new ApiException(422, "Informe {$label}.", 'validation_error');
        }
        $value = trim($value);
        $length = preg_match_all('/./us', $value);
        if ($value === '' || $length === false || $length > $maximum) {
            throw new ApiException(
                422,
                "O campo {$label} deve ter de 1 a {$maximum} caracteres.",
                'validation_error'
            );
        }

        return $value;
    }

    private function assertFields(array $input, array $allowed): void
    {
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw new ApiException(
                422,
                'Campo(s) não permitido(s): ' . implode(', ', $unknown),
                'validation_error'
            );
        }
    }
}
