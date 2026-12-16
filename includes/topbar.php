<?php
$user = current_user();
$userName = $user['name'] ?? 'User';
$userRole = ucwords(str_replace('_', ' ', $user['role'] ?? 'Employee'));
?>

<header class="h-[72px] bg-[#f6f7fb] flex items-center gap-2 sm:gap-4 px-3 lg:pr-5 sticky top-0 z-30">

    <button
        id="sidebar-toggle"
        type="button"
        class="lg:hidden p-2 rounded-full hover:bg-black/5 text-payvora-navy transition-colors"
        aria-label="Toggle navigation"
    >
        <i data-lucide="menu" class="w-5 h-5"></i>
    </button>

    <h2 class="hidden md:block w-32 shrink-0 truncate text-[22px] text-payvora-navy">
        <?= e($pageTitle ?? 'Dashboard') ?>
    </h2>

    <!-- Search -->
    <form action="<?= app_url('employees/index.php') ?>" method="get" role="search"
          class="flex-1 min-w-0 max-w-2xl flex items-center gap-3 h-12 px-4 sm:px-5 rounded-full bg-[#e9ecf5] focus-within:bg-white focus-within:shadow-md transition">
        <i data-lucide="search" class="w-5 h-5 shrink-0 text-payvora-muted"></i>
        <input type="search" name="q" placeholder="Search employees" aria-label="Search employees"
               class="w-full min-w-0 bg-transparent border-0 outline-none text-sm text-payvora-navy">
    </form>

    <div class="ml-auto flex items-center gap-1 sm:gap-2">

        <button type="button" aria-label="Notifications"
                class="p-2 rounded-full hover:bg-black/5 text-payvora-muted transition-colors">
            <i data-lucide="bell" class="w-5 h-5"></i>
        </button>

        <!-- Account menu -->
        <details class="relative">
            <summary aria-label="Account" class="list-none [&::-webkit-details-marker]:hidden cursor-pointer w-10 h-10 rounded-full bg-payvora-primary text-white flex items-center justify-center font-medium">
                <?= e(mb_strtoupper(mb_substr($userName, 0, 1))) ?>
            </summary>

            <div class="absolute right-0 mt-2 w-64 p-4 rounded-3xl bg-white shadow-xl border border-payvora-border text-center">
                <p class="text-sm font-medium text-payvora-navy"><?= e($userName) ?></p>
                <p class="text-xs text-payvora-muted break-all"><?= e($user['email'] ?? '') ?></p>
                <p class="text-xs text-payvora-muted mt-1"><?= e($userRole) ?></p>
                <a href="<?= app_url('logout.php') ?>"
                   class="mt-3 inline-block px-5 py-2 rounded-full border border-payvora-border text-sm text-payvora-navy hover:bg-payvora-light">
                    Sign out
                </a>
            </div>
        </details>

    </div>

</header>