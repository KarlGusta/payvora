
<?php
$user = current_user();
?>

<header class="h-20 bg-white border-b border-gray-200 flex items-center justify-between px-5 lg:px-8 sticky top-0 z-30">

    <!-- Left Section -->
    <div class="flex items-center gap-4">

        <button
            id="sidebar-toggle"
            type="button"
            class="lg:hidden p-2 rounded-lg hover:bg-gray-100 text-gray-600"
            aria-label="Toggle navigation"
        >
            <i data-lucide="menu" class="w-6 h-6"></i>
        </button>

        <div>
            <h2 class="text-lg font-semibold text-gray-900">
                <?= e($pageTitle ?? 'Dashboard') ?>
            </h2>
            <p class="text-xs text-gray-500 hidden sm:block">
                Welcome to your workspace
            </p>
        </div>

    </div>

    <!-- Right Section -->
    <div class="flex items-center gap-3">

        <button
            type="button"
            class="p-2.5 rounded-lg hover:bg-gray-100 text-gray-500"
            aria-label="Notifications"
        >
            <i data-lucide="bell" class="w-5 h-5"></i>
        </button>

        <div class="h-8 w-px bg-gray-200 mx-1"></div>

        <div class="flex items-center gap-3">

            <div class="hidden sm:block text-right">
                <p class="text-sm font-semibold text-gray-800">
                    <?= e($user['name'] ?? 'User') ?>
                </p>

                <p class="text-xs text-gray-500">
                    <?= e(ucwords(str_replace('_', ' ', $user['role'] ?? 'Employee'))) ?>
                </p>
            </div>

            <div class="w-10 h-10 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold">
                <?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?>
            </div>

        </div>

    </div>

</header>
