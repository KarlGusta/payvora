<?php
$user = current_user();
?>

<header class="h-16 bg-white border-b border-payvora-border flex items-center justify-between px-4 lg:px-6 sticky top-0 z-30">

    <!-- Left Section -->
    <div class="flex items-center gap-3">

        <button
            id="sidebar-toggle"
            type="button"
            class="lg:hidden p-2 rounded-full hover:bg-payvora-subtle text-payvora-muted transition-colors"
            aria-label="Toggle navigation"
        >
            <i data-lucide="menu" class="w-5 h-5"></i>
        </button>

        <div>
            <h2 class="text-base font-medium text-payvora-navy leading-tight">
                <?= e($pageTitle ?? 'Dashboard') ?>
            </h2>
            <p class="text-xs text-payvora-muted hidden sm:block mt-0.5">
                Welcome to your workspace
            </p>
        </div>

    </div>

    <!-- Right Section -->
    <div class="flex items-center gap-1.5">

        <button
            type="button"
            class="p-2 rounded-full hover:bg-payvora-subtle text-payvora-muted transition-colors"
            aria-label="Notifications"
        >
            <i data-lucide="bell" class="w-5 h-5"></i>
        </button>

        <div class="h-6 w-px bg-payvora-border mx-2 hidden sm:block"></div>

        <div class="flex items-center gap-2.5 pl-1">

            <div class="hidden sm:block text-right">
                <p class="text-sm font-medium text-payvora-navy leading-tight">
                    <?= e($user['name'] ?? 'User') ?>
                </p>

                <p class="text-xs text-payvora-muted leading-tight">
                    <?= e(ucwords(str_replace('_', ' ', $user['role'] ?? 'Employee'))) ?>
                </p>
            </div>

            <div class="w-8 h-8 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center font-medium text-sm">
                <?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?>
            </div>

        </div>

    </div>

</header>
