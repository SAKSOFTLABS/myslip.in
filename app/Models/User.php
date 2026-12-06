<?php
namespace App\Models;

use App\Core\Model;

class User extends Model
{
    protected string $table = 'users';
    protected bool $tenantScoped = false;

    public function findByEmail(string $email): ?array
    {
        return $this->db->fetchOne("SELECT * FROM `users` WHERE LOWER(`email`) = LOWER(:email) LIMIT 1", ['email' => trim($email)]);
    }

    public function findByUsername(string $username): ?array
    {
        return $this->db->fetchOne("SELECT * FROM `users` WHERE LOWER(`username`) = LOWER(:username) LIMIT 1", ['username' => trim($username)]);
    }

    /**
     * Locate a user by either email address or username (case-insensitive).
     * Gracefully falls back to email-only lookup if the `username` column has not been migrated yet.
     */
    public function findByLoginIdentifier(string $identifier): ?array
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return null;
        }
        try {
            return $this->db->fetchOne(
                "SELECT * FROM `users` WHERE LOWER(`email`) = LOWER(:ident1) OR LOWER(`username`) = LOWER(:ident2) LIMIT 1",
                ['ident1' => $clean, 'ident2' => $clean]
            );
        } catch (\Throwable $e) {
            return $this->findByEmail($clean);
        }
    }

    public function findByMobile(string $mobile): ?array
    {
        return $this->db->fetchOne("SELECT * FROM `users` WHERE `mobile` = :mobile LIMIT 1", ['mobile' => $mobile]);
    }
}
