
<?php

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/functions.php';

if (!empty($_SESSION['user_id'])) {
    redirect(app_url('company/dashboard.php'));
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payvora | Global HR & Payroll Management</title>

    <meta name="description" content="Simplify employee management, automate payroll and manage your global workforce with Payvora.">

    <script src="https://cdn.tailwindcss.com"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script src="https://unpkg.com/lucide@latest"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif']
                    },
                    colors: {
                        primary: '#4F46E5',
                        dark: '#111827'
                    }
                }
            }
        }
    </script>
</head>

<body class="font-sans text-gray-800 antialiased bg-white">

    <!-- Navigation -->
    <header class="border-b border-gray-100 sticky top-0 bg-white/95 backdrop-blur z-50">
        <nav class="max-w-7xl mx-auto px-6 h-20 flex items-center justify-between">

            <a href="<?= app_url() ?>" class="flex items-center gap-2">
                <div class="w-10 h-10 bg-indigo-600 rounded-xl flex items-center justify-center text-white font-bold text-xl">
                    P
                </div>
                <span class="text-2xl font-extrabold tracking-tight text-gray-900">
                    payvora
                </span>
            </a>

            <div class="hidden md:flex items-center gap-8 text-sm font-medium text-gray-600">
                <a href="#features" class="hover:text-indigo-600">Features</a>
                <a href="#solutions" class="hover:text-indigo-600">Solutions</a>
                <a href="#countries" class="hover:text-indigo-600">Global Payroll</a>
                <a href="#about" class="hover:text-indigo-600">About</a>
            </div>

            <div class="flex items-center gap-3">
                <a href="<?= app_url('login.php') ?>"
                   class="hidden sm:inline-block text-sm font-semibold text-gray-700 hover:text-indigo-600">
                    Log in
                </a>

                <a href="<?= app_url('register.php') ?>"
                   class="bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-3 rounded-lg text-sm font-semibold transition">
                    Get Started
                </a>
            </div>

        </nav>
    </header>


    <!-- Hero Section -->
    <section class="bg-gradient-to-br from-indigo-50 via-white to-blue-50 overflow-hidden">

        <div class="max-w-7xl mx-auto px-6 py-24 lg:py-32 grid lg:grid-cols-2 gap-16 items-center">

            <div>

                <div class="inline-flex items-center gap-2 bg-indigo-100 text-indigo-700 px-4 py-2 rounded-full text-sm font-semibold mb-7">
                    <span class="w-2 h-2 rounded-full bg-indigo-600"></span>
                    Modern HR & Payroll Software
                </div>

                <h1 class="text-4xl md:text-6xl font-extrabold text-gray-950 leading-tight tracking-tight">
                    Manage Your People.
                    <span class="text-indigo-600">Simplify Payroll.</span>
                </h1>

                <p class="mt-7 text-lg text-gray-600 leading-relaxed max-w-xl">
                    Everything your business needs to manage employees,
                    process payroll and grow its workforce across borders.
                    One powerful platform.
                </p>

                <div class="mt-9 flex flex-wrap gap-4">

                    <a href="<?= app_url('register.php') ?>"
                       class="bg-indigo-600 hover:bg-indigo-700 text-white px-7 py-4 rounded-xl font-semibold shadow-lg shadow-indigo-200 transition">
                        Start Managing Your Workforce
                    </a>

                    <a href="#features"
                       class="border border-gray-300 hover:border-indigo-500 px-7 py-4 rounded-xl font-semibold text-gray-700 transition">
                        Explore Features
                    </a>

                </div>

                <div class="mt-9 flex flex-wrap gap-6 text-sm text-gray-500">

                    <div class="flex items-center gap-2">
                        <i data-lucide="check-circle" class="w-5 h-5 text-green-600"></i>
                        Employee Management
                    </div>

                    <div class="flex items-center gap-2">
                        <i data-lucide="check-circle" class="w-5 h-5 text-green-600"></i>
                        Global Payroll
                    </div>

                </div>

            </div>


            <!-- Dashboard Preview -->
            <div class="relative">

                <div class="absolute -top-10 -right-10 w-64 h-64 bg-indigo-200 rounded-full blur-3xl opacity-40"></div>

                <div class="relative bg-white rounded-2xl shadow-2xl border border-gray-100 p-6">

                    <div class="flex items-center justify-between mb-8">
                        <div>
                            <p class="text-sm text-gray-500">Overview</p>
                            <h3 class="text-xl font-bold text-gray-900">Workforce Dashboard</h3>
                        </div>

                        <div class="w-10 h-10 rounded-lg bg-indigo-100 flex items-center justify-center text-indigo-600">
                            <i data-lucide="layout-dashboard"></i>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">

                        <div class="bg-indigo-50 p-5 rounded-xl">
                            <p class="text-sm text-gray-500">Total Employees</p>
                            <h4 class="text-3xl font-bold mt-2">248</h4>
                            <p class="text-xs text-indigo-600 mt-2">Workforce overview</p>
                        </div>

                        <div class="bg-green-50 p-5 rounded-xl">
                            <p class="text-sm text-gray-500">Active Employees</p>
                            <h4 class="text-3xl font-bold mt-2">236</h4>
                            <p class="text-xs text-green-600 mt-2">Active workforce</p>
                        </div>

                        <div class="bg-purple-50 p-5 rounded-xl">
                            <p class="text-sm text-gray-500">Departments</p>
                            <h4 class="text-3xl font-bold mt-2">12</h4>
                            <p class="text-xs text-purple-600 mt-2">Across the company</p>
                        </div>

                        <div class="bg-orange-50 p-5 rounded-xl">
                            <p class="text-sm text-gray-500">Payroll Status</p>
                            <h4 class="text-2xl font-bold mt-3">Ready</h4>
                            <p class="text-xs text-orange-600 mt-2">Illustrative preview</p>
                        </div>

                    </div>

                    <div class="mt-6 border border-gray-100 rounded-xl p-5">

                        <div class="flex justify-between items-center mb-5">
                            <h4 class="font-semibold">Recent Activity</h4>
                            <span class="text-xs text-gray-400">Preview</span>
                        </div>

                        <div class="space-y-5">

                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 bg-green-100 text-green-600 rounded-full flex items-center justify-center">
                                    <i data-lucide="user-plus" class="w-4 h-4"></i>
                                </div>
                                <div>
                                    <p class="text-sm font-semibold">Employee Management</p>
                                    <p class="text-xs text-gray-500">Manage your workforce</p>
                                </div>
                            </div>

                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 bg-indigo-100 text-indigo-600 rounded-full flex items-center justify-center">
                                    <i data-lucide="wallet" class="w-4 h-4"></i>
                                </div>
                                <div>
                                    <p class="text-sm font-semibold">Payroll Management</p>
                                    <p class="text-xs text-gray-500">Organise salary processing</p>
                                </div>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- Features -->
    <section id="features" class="py-24">

        <div class="max-w-7xl mx-auto px-6">

            <div class="text-center max-w-2xl mx-auto mb-16">
                <p class="text-indigo-600 font-semibold text-sm uppercase tracking-wider">
                    Powerful Features
                </p>

                <h2 class="text-3xl md:text-4xl font-extrabold mt-4 text-gray-950">
                    Everything Your HR Team Needs
                </h2>

                <p class="text-gray-500 mt-5 leading-relaxed">
                    Simplify everyday HR operations with tools designed
                    to help businesses manage their people more effectively.
                </p>
            </div>


            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-7">

                <?php

                $features = [
                    [
                        'users',
                        'Employee Management',
                        'Centralise employee records, personal details, contracts and organisational information.'
                    ],
                    [
                        'wallet',
                        'Smart Payroll',
                        'Organise salaries, allowances, deductions and payroll processing.'
                    ],
                    [
                        'calendar-check',
                        'Attendance Management',
                        'Monitor working hours, attendance, overtime and employee schedules.'
                    ],
                    [
                        'calendar-days',
                        'Leave Management',
                        'Manage leave requests, approvals, balances and leave policies.'
                    ],
                    [
                        'chart-no-axes-combined',
                        'HR Analytics',
                        'Access workforce insights and generate useful business reports.'
                    ],
                    [
                        'shield-check',
                        'Access Control',
                        'Manage permissions and protect sensitive company information.'
                    ]
                ];

                foreach ($features as $feature):
                ?>

                    <div class="p-8 rounded-2xl border border-gray-100 hover:border-indigo-200 hover:shadow-xl transition">

                        <div class="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center mb-6">
                            <i data-lucide="<?= e($feature[0]) ?>" class="w-6 h-6"></i>
                        </div>

                        <h3 class="text-lg font-bold text-gray-900">
                            <?= e($feature[1]) ?>
                        </h3>

                        <p class="mt-3 text-gray-500 text-sm leading-relaxed">
                            <?= e($feature[2]) ?>
                        </p>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

    </section>


    <!-- Solutions -->
    <section id="solutions" class="py-24 bg-gray-50">

        <div class="max-w-7xl mx-auto px-6 grid lg:grid-cols-2 gap-16 items-center">

            <div>

                <p class="text-indigo-600 font-semibold text-sm uppercase tracking-wider">
                    One Connected Platform
                </p>

                <h2 class="text-3xl md:text-4xl font-extrabold text-gray-950 mt-4 leading-tight">
                    Spend Less Time Managing Processes. More Time Growing Your Business.
                </h2>

                <p class="text-gray-500 mt-6 leading-relaxed">
                    Bring employee information, payroll operations and
                    workforce management together in one organised system.
                </p>

                <div class="mt-8 space-y-5">

                    <div class="flex gap-4">
                        <i data-lucide="check-circle" class="text-indigo-600 w-6 h-6 shrink-0"></i>
                        <div>
                            <h4 class="font-semibold">Centralised Employee Records</h4>
                            <p class="text-sm text-gray-500 mt-1">Keep your workforce information organised.</p>
                        </div>
                    </div>

                    <div class="flex gap-4">
                        <i data-lucide="check-circle" class="text-indigo-600 w-6 h-6 shrink-0"></i>
                        <div>
                            <h4 class="font-semibold">Flexible Payroll Configuration</h4>
                            <p class="text-sm text-gray-500 mt-1">Support different payroll structures and countries.</p>
                        </div>
                    </div>

                    <div class="flex gap-4">
                        <i data-lucide="check-circle" class="text-indigo-600 w-6 h-6 shrink-0"></i>
                        <div>
                            <h4 class="font-semibold">Better Workforce Visibility</h4>
                            <p class="text-sm text-gray-500 mt-1">Understand your workforce through useful reports.</p>
                        </div>
                    </div>

                </div>

            </div>


            <div class="bg-white rounded-2xl p-8 shadow-sm border border-gray-100">

                <div class="flex items-center gap-4 mb-8">
                    <div class="w-12 h-12 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center">
                        <i data-lucide="globe" class="w-6 h-6"></i>
                    </div>

                    <div>
                        <h3 class="font-bold text-xl">Built for Global Businesses</h3>
                        <p class="text-sm text-gray-500">Manage teams across borders.</p>
                    </div>
                </div>

                <div class="space-y-4">

                    <?php foreach (['Employee Records', 'Payroll Processing', 'Country Configurations', 'Workforce Reporting'] as $item): ?>

                        <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
                            <span class="font-medium text-gray-700"><?= e($item) ?></span>
                            <i data-lucide="check-circle" class="w-5 h-5 text-green-600"></i>
                        </div>

                    <?php endforeach; ?>

                </div>

            </div>

        </div>

    </section>


    <!-- Countries -->
    <section id="countries" class="py-24">

        <div class="max-w-7xl mx-auto px-6 text-center">

            <p class="text-indigo-600 font-semibold text-sm uppercase tracking-wider">
                Global Reach
            </p>

            <h2 class="text-3xl md:text-4xl font-extrabold mt-4 text-gray-950">
                Payroll Without Borders
            </h2>

            <p class="text-gray-500 mt-5 max-w-2xl mx-auto">
                Build and manage payroll operations across different
                countries, currencies and statutory requirements.
            </p>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4 mt-12">

                <?php

                $countries = [
                    'Kenya',
                    'Uganda',
                    'Tanzania',
                    'Rwanda',
                    'Ghana',
                    'Nigeria',
                    'South Africa',
                    'United Kingdom',
                    'United States'
                ];

                foreach ($countries as $country):
                ?>

                    <div class="border border-gray-200 rounded-xl p-5 hover:border-indigo-300 hover:shadow-md transition">
                        <i data-lucide="globe-2" class="w-7 h-7 text-indigo-600 mx-auto mb-3"></i>
                        <p class="font-semibold text-gray-800 text-sm">
                            <?= e($country) ?>
                        </p>
                    </div>

                <?php endforeach; ?>

            </div>

            <p class="text-xs text-gray-400 mt-6">
                Country coverage and payroll compliance features will be introduced progressively.
            </p>

        </div>

    </section>


    <!-- About -->
    <section id="about" class="py-20 bg-indigo-600 text-white">

        <div class="max-w-5xl mx-auto px-6 text-center">

            <h2 class="text-3xl md:text-4xl font-extrabold">
                Your People. Your Payroll. One Platform.
            </h2>

            <p class="mt-6 text-indigo-100 text-lg max-w-2xl mx-auto leading-relaxed">
                Take control of your workforce management with Payvora.
                Bring your HR operations together and build a better
                employee management experience.
            </p>

            <a href="<?= app_url('register.php') ?>"
               class="inline-block mt-9 bg-white text-indigo-700 hover:bg-indigo-50 px-8 py-4 rounded-xl font-bold transition">
                Get Started with Payvora
            </a>

        </div>

    </section>


    <!-- Footer -->
    <footer class="bg-gray-950 text-gray-400">

        <div class="max-w-7xl mx-auto px-6 py-16">

            <div class="grid md:grid-cols-4 gap-12">

                <div class="md:col-span-2">

                    <div class="flex items-center gap-2 text-white">
                        <div class="w-9 h-9 rounded-lg bg-indigo-600 flex items-center justify-center font-bold">
                            P
                        </div>
                        <span class="text-xl font-bold">payvora</span>
                    </div>

                    <p class="mt-5 max-w-sm text-sm leading-relaxed">
                        Modern HR and payroll management software
                        designed to simplify workforce management
                        for businesses around the world.
                    </p>

                </div>


                <div>
                    <h4 class="text-white font-semibold mb-5">Platform</h4>

                    <div class="space-y-3 text-sm">
                        <a href="#features" class="block hover:text-white">Features</a>
                        <a href="#solutions" class="block hover:text-white">Solutions</a>
                        <a href="#countries" class="block hover:text-white">Global Payroll</a>
                    </div>
                </div>


                <div>
                    <h4 class="text-white font-semibold mb-5">Account</h4>

                    <div class="space-y-3 text-sm">
                        <a href="<?= app_url('login.php') ?>" class="block hover:text-white">Log In</a>
                        <a href="<?= app_url('register.php') ?>" class="block hover:text-white">Register</a>
                    </div>
                </div>

            </div>

            <div class="border-t border-white/10 mt-14 pt-7 flex flex-col sm:flex-row justify-between gap-4 text-xs">
                <p>&copy; <?= date('Y') ?> Payvora. All rights reserved.</p>
                <p>HR & Payroll Management Platform</p>
            </div>

        </div>

    </footer>


    <script>
        lucide.createIcons();
    </script>

</body>
</html>
