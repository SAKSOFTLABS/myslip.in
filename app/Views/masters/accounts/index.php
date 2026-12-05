<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-journal-bookmark me-2 text-primary"></i> Chart of Accounts</h4>
        <p class="text-muted small mb-0">Assets, Liabilities, Incomes, Expenses, Cash/Bank accounts, and live ledger balances</p>
    </div>
    <a href="<?= url('/accounts/create') ?>" class="btn btn-primary-custom shadow-sm">
        <i class="bi bi-plus-lg me-1"></i> Add New Account
    </a>
</div>

<?php
$hasFilter = !empty($search) || !empty($selectedCategory) || !empty($selectedGroup) || !empty($selectedType) || !empty($selectedBalance);
?>
<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/accounts') ?>" method="GET" class="d-flex flex-wrap align-items-center gap-2 w-100">
            <div class="input-group input-group-sm" style="max-width: 280px;">
                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                <input type="search" name="search" class="form-control" placeholder="Search account, group, bank A/c, IFSC..." value="<?= e($search ?? '') ?>">
            </div>

            <select name="category" class="form-select form-select-sm" style="max-width: 145px;" onchange="this.form.submit()">
                <option value="">All Categories</option>
                <option value="assets" <?= ($selectedCategory ?? '') === 'assets' ? 'selected' : '' ?>>Assets</option>
                <option value="liabilities" <?= ($selectedCategory ?? '') === 'liabilities' ? 'selected' : '' ?>>Liabilities</option>
                <option value="capital" <?= ($selectedCategory ?? '') === 'capital' ? 'selected' : '' ?>>Capital</option>
                <option value="income" <?= ($selectedCategory ?? '') === 'income' ? 'selected' : '' ?>>Income</option>
                <option value="expenses" <?= ($selectedCategory ?? '') === 'expenses' ? 'selected' : '' ?>>Expenses</option>
            </select>

            <select name="group_id" class="form-select form-select-sm" style="max-width: 190px;" onchange="this.form.submit()">
                <option value="">All Account Groups</option>
                <?php foreach ($groups ?? [] as $grp): ?>
                    <option value="<?= (int)$grp['id'] ?>" <?= (isset($selectedGroup) && (int)$selectedGroup === (int)$grp['id']) ? 'selected' : '' ?>>
                        <?= e($grp['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="account_type" class="form-select form-select-sm" style="max-width: 155px;" onchange="this.form.submit()">
                <option value="">All Types</option>
                <option value="cash" <?= ($selectedType ?? '') === 'cash' ? 'selected' : '' ?>>Cash Accounts</option>
                <option value="bank" <?= ($selectedType ?? '') === 'bank' ? 'selected' : '' ?>>Bank Accounts</option>
                <option value="ledger" <?= ($selectedType ?? '') === 'ledger' ? 'selected' : '' ?>>Ledger Accounts</option>
                <option value="system" <?= ($selectedType ?? '') === 'system' ? 'selected' : '' ?>>System Accounts</option>
                <option value="custom" <?= ($selectedType ?? '') === 'custom' ? 'selected' : '' ?>>Custom Accounts</option>
            </select>

            <select name="balance" class="form-select form-select-sm" style="max-width: 155px;" onchange="this.form.submit()">
                <option value="">All Balances</option>
                <option value="nonzero" <?= ($selectedBalance ?? '') === 'nonzero' ? 'selected' : '' ?>>Non-Zero Only</option>
                <option value="dr" <?= ($selectedBalance ?? '') === 'dr' ? 'selected' : '' ?>>Debit (Dr)</option>
                <option value="cr" <?= ($selectedBalance ?? '') === 'cr' ? 'selected' : '' ?>>Credit (Cr)</option>
                <option value="zero" <?= ($selectedBalance ?? '') === 'zero' ? 'selected' : '' ?>>Zero Balance</option>
            </select>

            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
            <?php if ($hasFilter): ?>
                <a href="<?= url('/accounts') ?>" class="btn btn-sm btn-light border">Reset</a>
            <?php endif; ?>

            <span class="badge bg-light text-secondary border ms-auto">
                <?= count($accounts) ?> <?= count($accounts) === 1 ? 'Account' : 'Accounts' ?>
            </span>
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Account Name</th>
                        <th>Group / Category</th>
                        <th class="text-center">Account Type</th>
                        <th class="text-end">Total Debit (Dr)</th>
                        <th class="text-end">Total Credit (Cr)</th>
                        <th class="text-end">Net Balance</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($accounts)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                <i class="bi bi-journal-bookmark fs-3 d-block mb-1"></i>
                                <?php if ($hasFilter): ?>
                                    No accounts match your search or filter criteria. <a href="<?= url('/accounts') ?>">Reset filters</a>
                                <?php else: ?>
                                    No accounts found.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($accounts as $a): 
                            $debit = (float)$a['total_debit'] + (($a['balance_type'] === 'DR') ? (float)$a['opening_balance'] : 0);
                            $credit = (float)$a['total_credit'] + (($a['balance_type'] === 'CR') ? (float)$a['opening_balance'] : 0);
                            $net = $debit - $credit;
                        ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/accounts/ledger/' . $a['id']) ?>" class="fw-bold text-dark text-decoration-none">
                                        <?= e($a['account_name']) ?>
                                    </a>
                                    <?php if ($a['is_cash']): ?><span class="badge bg-success-subtle text-success ms-1">Cash</span><?php endif; ?>
                                    <?php if ($a['is_bank']): ?><span class="badge bg-info-subtle text-info ms-1">Bank</span><?php endif; ?>
                                    <?php if ($a['is_system']): ?><span class="badge bg-light text-muted border ms-1">System</span><?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold small"><?= e($a['group_name']) ?></div>
                                    <span class="badge bg-secondary-subtle text-secondary text-uppercase" style="font-size: 0.68rem;"><?= e($a['category']) ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border">
                                        <?= $a['is_cash'] ? 'Cash A/c' : ($a['is_bank'] ? 'Bank A/c' : 'Ledger A/c') ?>
                                    </span>
                                </td>
                                <td class="text-end"><?= $debit > 0 ? formatCurrency($debit, false) : '-' ?></td>
                                <td class="text-end"><?= $credit > 0 ? formatCurrency($credit, false) : '-' ?></td>
                                <td class="text-end fw-bold">
                                    <span class="text-<?= $net >= 0 ? 'dark' : 'danger' ?>">
                                        <?= formatCurrency(abs($net)) ?> <?= $net >= 0 ? 'Dr' : 'Cr' ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('/accounts/ledger/' . $a['id']) ?>" class="btn btn-outline-info" title="Ledger">
                                            <i class="bi bi-journal-text"></i>
                                        </a>
                                        <a href="<?= url('/accounts/edit/' . $a['id']) ?>" class="btn btn-outline-primary" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <?php if (!$a['is_system']): ?>
                                            <a href="<?= url('/accounts/delete/' . $a['id']) ?>" class="btn btn-outline-danger" title="Delete" onclick="return confirm('Delete this account?')">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
