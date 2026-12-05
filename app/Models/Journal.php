<?php
namespace App\Models;

use App\Core\Model;

class Journal extends Model
{
    protected string $table = 'journals';
    protected bool $tenantScoped = true;

    public function getJournalWithEntries(int $id): ?array
    {
        $companyId = $this->getCompanyId();
        $journal = $this->db->fetchOne(
            "SELECT j.*, u.full_name as created_by_name
             FROM `journals` j
             LEFT JOIN `users` u ON j.created_by = u.id
             WHERE j.id = :id AND j.company_id = :comp_id
             LIMIT 1",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if (!$journal) {
            return null;
        }

        $entries = $this->db->fetchAll(
            "SELECT je.*, a.account_name, ag.name as group_name, ag.category
             FROM `journal_entries` je
             JOIN `accounts` a ON je.account_id = a.id
             LEFT JOIN `account_groups` ag ON a.group_id = ag.id
             WHERE je.journal_id = :jrn_id AND je.company_id = :comp_id
             ORDER BY je.id ASC",
            ['jrn_id' => $id, 'comp_id' => $companyId]
        );

        $ledgerEntries = $this->db->fetchAll(
            "SELECT le.*, a.account_name, ag.name as group_name
             FROM `ledger_entries` le
             JOIN `accounts` a ON le.account_id = a.id
             LEFT JOIN `account_groups` ag ON a.group_id = ag.id
             WHERE le.company_id = :comp_id AND le.voucher_type = 'journal' AND le.voucher_id = :jrn_id AND le.is_cancelled = 0
             ORDER BY le.id ASC",
            ['comp_id' => $companyId, 'jrn_id' => $id]
        );

        if (empty($entries) && !empty($ledgerEntries)) {
            $entries = $ledgerEntries;
        }

        $journal['entries'] = $entries;
        $journal['ledger_entries'] = $ledgerEntries;
        return $journal;
    }
}
