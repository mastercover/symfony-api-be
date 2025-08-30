<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

class UserChecker implements UserCheckerInterface
{
    private HttpKernelInterface $httpKernel;
    private EntityManagerInterface $em;

    public function __construct(HttpKernelInterface $httpKernel, EntityManagerInterface $em)
    {
        $this->httpKernel = $httpKernel;
        $this->em = $em;
    }

    public function checkPreAuth(UserInterface $user): void
    {
        // Chỉ xử lý User của app
        if (!$user instanceof User) {
            return;
        }

        // 1) Chặn nếu status không phải 'active'
        if (method_exists($user, 'getStatus') && $user->getStatus() !== 'active') {
            throw new CustomUserMessageAuthenticationException(
                'Tài khoản của bạn đang không hoạt động. Vui lòng liên hệ hỗ trợ.'
            );
        }

        // 2) Chặn nếu chưa xác minh email (is_verified != 1)
        if (method_exists($user, 'isVerified') && $user->isVerified() !== true) {
            $canSend = true;
            if (method_exists($user, 'getLastVerificationSentAt') && method_exists($user, 'setLastVerificationSentAt')) {
                $last = $user->getLastVerificationSentAt();
                if ($last instanceof \DateTimeInterface) {
                    $next = (DateTimeImmutable::createFromInterface($last))->add(new DateInterval('PT10M'));
                    $canSend = (new DateTimeImmutable()) >= $next;
                }
            }

            if ($canSend) {
                try {
                    // Gửi lại email xác minh
                    // Nếu bạn dùng EmailVerifier (SymfonyCasts), thường sẽ là:
                    // $this->emailVerifier->sendEmailConfirmation('app_verify_email', $user, $templatedEmail);
                    $this->mailer->send($user);

                    // cập nhật mốc thời gian (nếu có field)
                    if (method_exists($user, 'setLastVerificationSentAt')) {
                        $user->setLastVerificationSentAt(new DateTimeImmutable());
                    }
                } catch (\Throwable $e) {
                    // Không tiết lộ lỗi nội bộ cho người dùng
                    throw new CustomUserMessageAuthenticationException(
                        'Email của bạn chưa được xác minh. Vui lòng thử lại sau ít phút.'
                    );
                }
            }

            // Chặn đăng nhập với thông báo “mù”
            throw new CustomUserMessageAuthenticationException(
                'Email của bạn chưa được xác minh. Chúng tôi đã gửi lại liên kết xác nhận.'
            );
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
        // Không cần xử lý thêm sau khi xác thực
    }
}