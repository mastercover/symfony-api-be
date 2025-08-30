<?php

namespace App\Controller\Api;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Annotation\Route;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use App\Repository\UserRepository;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Predis\Client as RedisClient;
use Symfony\Component\HttpFoundation\{Request, Response, JsonResponse, Cookie};
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;

class ProfileController extends AbstractController
{
    private JWTEncoderInterface $jwtEncoder;
    private UserRepository $users;
    private JWTTokenManagerInterface $jwtManager;
    private RedisClient $redis;
    private UserProviderInterface $userProvider;

    public function __construct(
        JWTEncoderInterface $jwtEncoder,
        UserRepository $users,
        RedisClient $redis,
        JWTTokenManagerInterface $jwtManager,
        UserProviderInterface $userProvider
    ) {
        $this->jwtEncoder = $jwtEncoder;
        $this->users = $users;
        $this->redis = $redis;
        $this->jwtManager = $jwtManager;
        $this->userProvider = $userProvider;
    }

    /**
     * @Route("/api/me", name="api_me", methods={"GET"})
     */
    public function me(Request $request): JsonResponse
    {
        $auth = $request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
            return $this->json(['message' => 'Missing Bearer token'], 401);
        }
        $jwt = $m[1];

        // 🔹 1) Kiểm tra token có bị blacklist trong Redis không
        if ($this->redis->get('blacklist:' . sha1($jwt))) {
            return $this->json(['message' => 'Token has been revoked'], 401);
        }

        // 2) Decode & verify (chữ ký, exp…). Ném exception nếu sai/hết hạn
        try {
            $payload = $this->jwtEncoder->decode($jwt);
        } catch (\Throwable $e) {
            return $this->json(['message' => 'Invalid/expired token'], 401);
        }

        // 3) Lấy định danh user (claim mặc định là "username")
        $identifier =
            $payload['username']
            ?? $payload['sub']
            ?? $payload['email']
            ?? null;

        if (!$identifier) {
            return $this->json(['message' => 'Token missing subject/username'], 401);
        }

        // 4) Tìm user theo provider (ví dụ theo email)
        $user = $this->users->findOneBy(['email' => $identifier]);
        if (!$user) {
            return $this->json(['message' => 'User not found'], 401);
        }

        $data = [
            'id'       => method_exists($user, 'getId') ? $user->getId() : null,
            'email'    => method_exists($user, 'getUserIdentifier')
                ? $user->getUserIdentifier()
                : (method_exists($user, 'getEmail') ? $user->getEmail() : null),
        ];
        return $this->json($data);
    }

    /**
     * @Route("/api/auth/logout", name="api_logout", methods={"POST"})
     */
    public function logout(Request $request): JsonResponse
    {
        $authHeader = $request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            return $this->json(['message' => 'Missing Bearer token'], 401);
        }
        $token = $m[1];

        try {
            $payload = $this->jwtEncoder->decode($token);
        } catch (\Throwable $e) {
            return $this->json(['message' => 'Invalid token'], 401);
        }

        if (!$payload || empty($payload['email'])) {
            return $this->json(['message' => 'Invalid token payload'], 401);
        }

        // Thời gian hết hạn còn lại
        $exp = $payload['exp'] ?? time();
        $ttl = $exp - time();
        if ($ttl < 0) {
            return $this->json(['message' => 'Token already expired'], 400);
        }

        // Đánh dấu token đã revoke trong Redis
        $this->redis->setex('blacklist:' . sha1($token), $ttl, '1');

        // Nếu có refresh token, xóa nó
        $refreshToken = $request->get('refresh_token');
        if ($refreshToken) {
            $this->redis->del('refresh:' . sha1($refreshToken));
        }

        return $this->json(['message' => 'Logged out successfully']);
    }
}
