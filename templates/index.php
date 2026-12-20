<?php
\OCP\Util::addScript('flzplaner', 'shared/api-client');
\OCP\Util::addScript('flzplaner', 'shared/model');
\OCP\Util::addScript('flzplaner', 'shared/repository');
\OCP\Util::addScript('flzplaner', 'shared/ui');
\OCP\Util::addScript('flzplaner', 'shared/overlay');
\OCP\Util::addScript('flzplaner', 'shared/app-shell');
\OCP\Util::addScript('flzplaner', 'shared/components');
\OCP\Util::addScript('flzplaner', 'admin-access');
\OCP\Util::addScript('flzplaner', 'modules/api');
\OCP\Util::addScript('flzplaner', 'modules/ui');
\OCP\Util::addScript('flzplaner', 'models/assistant');
\OCP\Util::addScript('flzplaner', 'models/shift-candidate');
\OCP\Util::addScript('flzplaner', 'models/shift-definition');
\OCP\Util::addScript('flzplaner', 'models/shift-slot');
\OCP\Util::addScript('flzplaner', 'models/team-settings');
\OCP\Util::addScript('flzplaner', 'models/team');
\OCP\Util::addScript('flzplaner', 'models/day-note');
\OCP\Util::addScript('flzplaner', 'repositories/plan-repository');
\OCP\Util::addScript('flzplaner', 'components/candidate-chip');
\OCP\Util::addScript('flzplaner', 'components/day-note-control');
\OCP\Util::addScript('flzplaner', 'components/assignment-control');
\OCP\Util::addScript('flzplaner', 'components/shift-settings-list');
\OCP\Util::addScript('flzplaner', 'components/month-plan');
\OCP\Util::addScript('flzplaner', 'components/workload-panel');
\OCP\Util::addScript('flzplaner', 'components/settings-panel');
\OCP\Util::addScript('flzplaner', 'components/plan-chrome');
\OCP\Util::addScript('flzplaner', 'components/plan-panel');
\OCP\Util::addScript('flzplaner', 'modules/plan-app');
\OCP\Util::addScript('flzplaner', 'main');
\OCP\Util::addStyle('flzplaner', 'style');
?>

<?php require __DIR__ . '/partials/frontend/header.php'; ?>

<?php require __DIR__ . '/partials/frontend/tabs.php'; ?>

<?php require __DIR__ . '/partials/frontend/notice.php'; ?>
<?php require __DIR__ . '/partials/frontend/panel-main.php'; ?>

    <?php if (($_['showMissingAdminGrant'] ?? false) || ($_['canManageAdminAccess'] ?? false)): ?>
<?php require __DIR__ . '/partials/frontend/admin-access-overlay.php'; ?>
    <?php endif; ?>
</div>
