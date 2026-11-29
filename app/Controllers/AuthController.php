<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Security;
use App\Core\Database;
use App\Models\User;
use App\Models\Company;
use App\Models\AuditLog;
use App\Services\MailService;

class AuthController extends Controller
{
    private User $userModel;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
    }

    public function showLogin(): void
    {
        if (Session::isAuthenticated()) {
            $this->redirect('/dashboard');
        }
        $this->view('auth.login', ['pageTitle' => 'Login'], 'auth');
    }

    public function login(): void
    {
        $this->validateCsrf();

        $email = trim($this->request->input('email', ''));
        $password = $this->request->input('password', '');

        if (empty($email) || empty($password)) {
            $this->flash('danger', 'Please enter both email and password.');
            $this->redirect('/login');
        }

        $user = $this->userModel->findByEmail($email);

        if (!$user || !Security::verifyPassword($password, $user['password_hash'])) {
            $this->flash('danger', 'Invalid email or password.');
            $this->redirect('/login');
        }

        if ($user['status'] !== 'active') {
            $this->flash('danger', 'Your account is suspended. Please contact support.');
            $this->redirect('/login');
        }

        // Update last login
        $db = Database::getInstance();
        $db->execute("UPDATE `users` SET `last_login_at` = NOW() WHERE `id` = :id", ['id' => $user['id']]);

        // Login Session
        Session::login($user);
        AuditLog::log('Login', 'Auth', $user['id']);

        if ($user['is_super_admin']) {
            $this->flash('success', 'Welcome back, Super Admin!');
            $this->redirect('/sakadmin');
        }

        // Resolve Tenant
        $companyModel = new Company();
        $companies = $companyModel->getUserCompanies((int)$user['id']);

        if (empty($companies)) {
            $this->flash('info', 'Welcome to MYSLIP! Let us create your first business company.');
            $this->redirect('/company/create');
        }

        // Select first active company
        $comp = $companies[0];
        $fy = $db->fetchOne("SELECT * FROM `financial_years` WHERE `company_id` = :comp_id AND `is_current` = 1 LIMIT 1", ['comp_id' => $comp['id']]);
        Session::setTenant($comp, $fy, (int)$comp['role_id']);

        $this->flash('success', "Logged in successfully as {$user['full_name']}.");
        $this->redirect('/dashboard');
    }

    public function showRegister(): void
    {
        if (Session::isAuthenticated()) {
            $this->redirect('/dashboard');
        }
        $this->view('auth.register', ['pageTitle' => 'Create Free Account'], 'auth');
        // Clear old inputs after displaying view so subsequent clean visits don't show old data
        Session::remove('_old_input');
    }

    public function register(): void
    {
        $this->validateCsrf();

        $fullName = trim($this->request->input('full_name', ''));
        $email = strtolower(trim($this->request->input('email', '')));
        $mobile = trim($this->request->input('mobile', ''));
        $password = $this->request->input('password', '');
        $confirmPassword = $this->request->input('confirm_password', '');

        // Preserve input values so the user does not have to retype everything
        Session::set('_old_input', [
            'full_name' => $fullName,
            'email' => $email,
            'mobile' => $mobile
        ]);

        if (empty($fullName) || empty($email) || empty($mobile) || empty($password)) {
            $this->flash('danger', 'Please fill in all required fields.');
            $this->redirect('/register');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('danger', 'Registration not possible: Invalid email address format (' . $email . ').');
            $this->redirect('/register');
        }

        // Normalize 10-digit mobile number
        $cleanMobile = preg_replace('/[^0-9]/', '', $mobile);
        if (str_starts_with($cleanMobile, '91') && strlen($cleanMobile) === 12) {
            $cleanMobile = substr($cleanMobile, 2);
        } elseif (str_starts_with($cleanMobile, '0') && strlen($cleanMobile) === 11) {
            $cleanMobile = substr($cleanMobile, 1);
        }

        if (!preg_match('/^[0-9]{10}$/', $cleanMobile)) {
            $this->flash('danger', 'Registration not possible: Mobile number must be a valid 10-digit number (' . $mobile . ').');
            $this->redirect('/register');
        }
        $mobile = $cleanMobile;

        if (strlen($password) < 6) {
            $this->flash('danger', 'Registration not possible: Password must be at least 6 characters long.');
            $this->redirect('/register');
        }

        if ($password !== $confirmPassword) {
            $this->flash('danger', 'Registration not possible: Passwords do not match. Please re-enter.');
            $this->redirect('/register');
        }

        // Check if email already registered
        if ($this->userModel->findByEmail($email)) {
            $this->flash('danger', 'Registration not possible: Email [' . $email . '] is already registered. Please log in or use a different email.');
            $this->redirect('/register');
        }

        // Check if mobile number already registered
        if ($this->userModel->findByMobile($mobile)) {
            $this->flash('danger', 'Registration not possible: Mobile number [' . $mobile . '] is already registered. Please log in or use a different number.');
            $this->redirect('/register');
        }

        // All validations passed! Clear temporary old input
        Session::remove('_old_input');

        $token = Security::randomToken(32);
        $userId = $this->userModel->create([
            'full_name' => $fullName,
            'email' => $email,
            'mobile' => $mobile,
            'password_hash' => Security::hashPassword($password),
            'is_super_admin' => 0,
            'is_email_verified' => 1, // Auto-verify on registration for smooth trial onboarding
            'verification_token' => $token,
            'status' => 'active'
        ]);

        $user = $this->userModel->find($userId);
        Session::login($user);
        AuditLog::log('User Registered', 'Auth', $userId);

        // Send Welcome Email to newly registered tenant via SMTP
        MailService::sendWelcomeEmail($user);

        $this->flash('success', 'Your account has been created! A welcome email has been sent to your registered address. Please configure your company details.');
        $this->redirect('/company/create');
    }

    public function logout(): void
    {
        AuditLog::log('Logout', 'Auth', Session::getUserId());
        Session::destroy();
        $this->redirect('/login');
    }

    public function showForgotPassword(): void
    {
        $this->view('auth.forgot_password', ['pageTitle' => 'Forgot Password'], 'auth');
    }

    public function forgotPassword(): void
    {
        $this->sendResetLink();
    }

    public function sendResetLink(): void
    {
        $this->validateCsrf();
        $email = strtolower(trim($this->request->input('email', '')));

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('danger', 'Please enter a valid email address.');
            $this->redirect('/forgot-password');
        }

        $user = $this->userModel->findByEmail($email);
        if ($user) {
            $db = Database::getInstance();
            
            // Invalidate any older pending tokens for this email
            $db->execute("DELETE FROM `password_resets` WHERE `email` = :email", ['email' => $email]);

            $token = Security::randomToken(32);
            $db->execute("INSERT INTO `password_resets` (`email`, `token`, `expires_at`) VALUES (:email, :token, DATE_ADD(NOW(), INTERVAL 1 HOUR))", [
                'email' => $email,
                'token' => $token
            ]);

            $resetUrl = MailService::absoluteUrl('/reset-password?token=' . $token . '&email=' . urlencode($email));
            $mailSent = MailService::sendPasswordResetEmail($user['email'], $user['full_name'], $resetUrl, 60);

            AuditLog::log('Password Reset Requested', 'Auth', (int)$user['id']);

            if ($mailSent) {
                $this->flash('success', 'Password reset instructions have been sent to your email (' . htmlspecialchars($email) . '). Please check your inbox and spam folder.');
            } else {
                $this->flash('warning', 'A password reset token was generated, but there was an issue sending the email. Please contact support@myslip.in.');
            }
        } else {
            // Generic security response to prevent user enumeration
            $this->flash('info', 'If your email is registered with us, a password reset link has been sent. Please check your inbox and spam folder.');
        }

        $this->redirect('/forgot-password');
    }

    public function showResetPassword(): void
    {
        $token = trim($this->request->input('token', ''));
        $email = strtolower(trim($this->request->input('email', '')));

        if (empty($token) || empty($email)) {
            $this->flash('danger', 'Invalid or missing password reset link. Please request a new one.');
            $this->redirect('/forgot-password');
        }

        $db = Database::getInstance();
        $reset = $db->fetchOne(
            "SELECT * FROM `password_resets` WHERE `email` = :email AND `token` = :token AND `expires_at` >= NOW() LIMIT 1",
            ['email' => $email, 'token' => $token]
        );

        if (!$reset) {
            $this->flash('danger', 'This password reset link is invalid or has expired. Please request a new one.');
            $this->redirect('/forgot-password');
        }

        $this->view('auth.reset_password', [
            'pageTitle' => 'Reset Password',
            'token' => $token,
            'email' => $email
        ], 'auth');
    }

    public function resetPassword(): void
    {
        $this->validateCsrf();

        $token = trim($this->request->input('token', ''));
        $email = strtolower(trim($this->request->input('email', '')));
        $password = $this->request->input('password', '');
        $confirmPassword = $this->request->input('confirm_password', '');

        if (empty($token) || empty($email)) {
            $this->flash('danger', 'Invalid password reset request.');
            $this->redirect('/forgot-password');
        }

        if (strlen($password) < 6) {
            $this->flash('danger', 'Password must be at least 6 characters long.');
            $this->redirect('/reset-password?token=' . urlencode($token) . '&email=' . urlencode($email));
        }

        if ($password !== $confirmPassword) {
            $this->flash('danger', 'Passwords do not match. Please re-enter.');
            $this->redirect('/reset-password?token=' . urlencode($token) . '&email=' . urlencode($email));
        }

        $db = Database::getInstance();
        $reset = $db->fetchOne(
            "SELECT * FROM `password_resets` WHERE `email` = :email AND `token` = :token AND `expires_at` >= NOW() LIMIT 1",
            ['email' => $email, 'token' => $token]
        );

        if (!$reset) {
            $this->flash('danger', 'This password reset link is invalid or has expired. Please request a new one.');
            $this->redirect('/forgot-password');
        }

        $user = $this->userModel->findByEmail($email);
        if (!$user) {
            $this->flash('danger', 'User account not found.');
            $this->redirect('/forgot-password');
        }

        // Update user password hash
        $db->execute("UPDATE `users` SET `password_hash` = :hash WHERE `id` = :id", [
            'hash' => Security::hashPassword($password),
            'id' => $user['id']
        ]);

        // Remove all reset tokens for this email
        $db->execute("DELETE FROM `password_resets` WHERE `email` = :email", ['email' => $email]);

        // Audit log
        AuditLog::log('Password Reset Completed', 'Auth', (int)$user['id']);

        // Send security notification email
        MailService::sendPasswordChangedNotification($user['email'], $user['full_name']);

        $this->flash('success', 'Your password has been reset successfully! You can now log in with your new password.');
        $this->redirect('/login');
    }
}
