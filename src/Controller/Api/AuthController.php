<?php
namespace App\Controller\Api;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse; 
use Symfony\Component\Routing\Annotation\Route;
use App\Repository\UserRepository;
use App\Security\EmailVerifier;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

class AuthController extends AbstractController
{
    private EmailVerifier $emailVerifier;
    private EntityManagerInterface $entityManager;
    private ValidatorInterface $validator;

    public function __construct(EmailVerifier $emailVerifier,
                            EntityManagerInterface $entityManager,
                            ValidatorInterface $validator)
    {
        $this->emailVerifier = $emailVerifier;
        $this->entityManager = $entityManager;
        $this->validator = $validator;
    }
    /**
     * @Route("/api/auth/login", name="api_auth_login", methods={"POST"})
     */
    public function apiLogin(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $hasher,
        JWTTokenManagerInterface $jwt
    ): JsonResponse {
        $data = json_decode($request->getContent(), true) ?? [];
        $email = (string)($data['email'] ?? '');
        $password = (string)($data['password'] ?? '');

        /** @var User|null $user */
        $user = $entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        if (!$user || !$hasher->isPasswordValid($user, $password)) {
            return $this->json(['message' => 'Invalid credentials'], 401);
        }

        // Có thể add custom claims ở đây (roles, userId…)
        $token = $jwt->create($user);

        return $this->json([
            'token' => $token,
            'user'  => [
                'id' => $user->getId(),
                'email' => $user->getUserIdentifier(),
                'roles' => $user->getRoles(),
            ],
        ]);
    }

    /**
     * @Route("/api/auth/register", name="api_register", methods={"POST"})
     */
    public function apiRegister(Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $hasher,
        JWTTokenManagerInterface $jwt): JsonResponse
    {
        // 1) Lấy JSON body
        try {
            $data = $request->toArray(); // Symfony >= 5.1
        } catch (\Throwable $e) {
            $data = json_decode($request->getContent() ?: '{}', true) ?? [];
        }

        // 2) Validate input tối thiểu
        $constraints = new Assert\Collection([
            'email'     => [new Assert\NotBlank(), new Assert\Email()],
            'password'  => [new Assert\NotBlank(), new Assert\Length(['min' => 8])],
            'firstName' => new Assert\Optional([new Assert\Length(['max' => 100])]),
            'lastName'  => new Assert\Optional([new Assert\Length(['max' => 100])]),
        ]);
        $violations = $this->validator->validate($data, $constraints);
        if (count($violations) > 0) {
            $errors = [];
            foreach ($violations as $v) {
                $errors[$v->getPropertyPath()][] = $v->getMessage();
            }
            return new JsonResponse(['message' => 'Validation failed', 'errors' => $errors], 422);
        }

        // 3) Check email đã tồn tại?
        $repo = $entityManager->getRepository(User::class);
        if ($repo->findOneBy(['email' => $data['email']])) {
            return new JsonResponse(['message' => 'Email đã được sử dụng'], 409);
        }

        // 4) Tạo user
        $user = new User();
        $user->setEmail($data['email']);
        if (method_exists($user, 'setFirstName')) $user->setFirstName($data['firstName'] ?? '');
        if (method_exists($user, 'setLastName'))  $user->setLastName($data['lastName'] ?? '');
        $user->setPassword(
            $hasher->hashPassword(
                    $user,
                    $data['password']
                )
            );
        if (method_exists($user, 'setStatus'))     $user->setStatus('onHold');
        if (method_exists($user, 'setIsVerified')) $user->setIsVerified(false);
        if (method_exists($user, 'setRoles') && empty($user->getRoles())) {
            $user->setRoles(['ROLE_USER']);
        }

        try {
            $entityManager->persist($user);
            $entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            return new JsonResponse(['message' => 'Email đã được sử dụng'], 409);
        }

        // 5) Gửi email xác nhận (giống controller form của bạn)
        $this->emailVerifier->sendEmailConfirmation('app_verify_email', $user,
            (new TemplatedEmail())
                ->from(new Address('thanhctadev@gmail.com', 'MailBot'))
                ->to($user->getEmail())
                ->subject('Please Confirm your Email')
                ->htmlTemplate('registration/confirmation_email.html.twig')
        );

        // 6) Trả kết quả
        return $this->json([
            'message' => 'Đăng ký thành công. Vui lòng kiểm tra email để xác minh tài khoản.',
            'user' => [
                'id'        => $user->getId(),
                'email'     => $user->getEmail(),
                'firstName' => method_exists($user, 'getFirstName') ? $user->getFirstName() : null,
                'lastName'  => method_exists($user, 'getLastName') ? $user->getLastName() : null,
                'status'    => method_exists($user, 'getStatus') ? $user->getStatus() : null,
            ],
        ], 201);
    }
}
