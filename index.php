<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nigerian University Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'nigeria-green': '#008751',
                        'nigeria-white': '#FFFFFF',
                        'nigeria-dark': '#1a202c'
                    }
                }
            }
        }
    </script>
</head>
<body class="font-sans">
    <!-- Navigation -->
    <nav class="bg-white shadow-sm fixed w-full z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <div class="flex items-center space-x-2">
                    <div class="w-8 h-8 bg-nigeria-green rounded-full flex items-center justify-center">
                        <span class="text-white text-xs font-bold">NU</span>
                    </div>
                    <span class="font-semibold text-gray-800">Nigerian University</span>
                </div>
                <div class="hidden md:flex space-x-8">
                    <a href="#home" class="text-gray-600 hover:text-gray-900">Home</a>
                    <a href="#about" class="text-gray-600 hover:text-gray-900">About</a>
                    <a href="#academics" class="text-gray-600 hover:text-gray-900">Academics</a>
                    <a href="#portal" class="text-gray-600 hover:text-gray-900">Portal</a>
                </div>
                <a href="#portal" class="bg-nigeria-green text-white px-6 py-2 rounded-md hover:bg-green-700 transition">
                    Access Portal
                </a>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="home" class="pt-24 pb-16 bg-gradient-to-b from-gray-50 to-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid md:grid-cols-2 gap-12 items-center">
                <div>
                    <h1 class="text-5xl font-bold text-gray-900 mb-6">
                        Empowering Excellence<br>at Nigerian University
                    </h1>
                    <p class="text-gray-600 mb-8">
                        Discover world-class education that prepares you for tomorrow's challenges. Join thousands of students building their future with us.
                    </p>
                    <div class="flex space-x-4">
                        <a href="#portal" class="bg-nigeria-green text-white px-8 py-3 rounded-md hover:bg-green-700 transition">
                            Student Portal
                        </a>
                        <a href="#about" class="border border-gray-300 text-gray-700 px-8 py-3 rounded-md hover:bg-gray-50 transition">
                            Learn More
                        </a>
                    </div>
                </div>
                <div class="relative">
                    <img src="https://images.unsplash.com/photo-1523240795612-9a054b0db644?w=800&h=600&fit=crop" alt="Students" class="rounded-lg shadow-xl">
                    <div class="absolute -bottom-6 -right-6 bg-nigeria-green text-white p-6 rounded-lg shadow-lg">
                        <p class="text-2xl font-bold">50,000+</p>
                        <p class="text-sm">Active Students</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Academic Excellence -->
    <section id="academics" class="py-16 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <h2 class="text-4xl font-bold text-gray-900 mb-12 text-center">Academic Excellence</h2>
            <div class="grid md:grid-cols-2 gap-12 items-center">
                <div class="space-y-8">
                    <div class="flex items-start space-x-4">
                        <div class="w-12 h-12 bg-nigeria-green/10 rounded-lg flex items-center justify-center flex-shrink-0">
                            <svg class="w-6 h-6 text-nigeria-green" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-xl font-semibold text-gray-900 mb-2">Research Programs</h3>
                            <p class="text-gray-600">Our students and faculty engage in groundbreaking research that shapes the future of their fields across Nigeria and beyond.</p>
                        </div>
                    </div>
                    <div class="flex items-start space-x-4">
                        <div class="w-12 h-12 bg-nigeria-green/10 rounded-lg flex items-center justify-center flex-shrink-0">
                            <svg class="w-6 h-6 text-nigeria-green" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-xl font-semibold text-gray-900 mb-2">Innovation Hub</h3>
                            <p class="text-gray-600">State-of-the-art facilities and flexible learning paths designed to foster creativity and technological advancement.</p>
                        </div>
                    </div>
                    <div class="flex items-start space-x-4">
                        <div class="w-12 h-12 bg-nigeria-green/10 rounded-lg flex items-center justify-center flex-shrink-0">
                            <svg class="w-6 h-6 text-nigeria-green" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-xl font-semibold text-gray-900 mb-2">Global Network</h3>
                            <p class="text-gray-600">Join a diverse community of scholars from across Nigeria and Africa, fostering cross-cultural understanding.</p>
                        </div>
                    </div>
                </div>
                <div>
                    <img src="https://images.unsplash.com/photo-1562774053-701939374585?w=800&h=900&fit=crop" alt="Campus Building" class="rounded-lg shadow-xl">
                </div>
            </div>
        </div>
    </section>

    <!-- University Stats -->
    <section class="py-16 bg-gray-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <h2 class="text-4xl font-bold text-gray-900 mb-4 text-center">University Statistics</h2>
            <p class="text-gray-600 text-center mb-12">Excellence in Numbers</p>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-8">
                <div class="bg-white p-6 rounded-lg shadow-md text-center">
                    <img src="https://images.unsplash.com/photo-1522071820081-009f0129c71c?w=400&h=300&fit=crop" alt="Awards" class="w-full h-40 object-cover rounded-lg mb-4">
                    <h3 class="text-3xl font-bold text-gray-900 mb-2">150+</h3>
                    <p class="text-gray-600">Academic Awards</p>
                </div>
                <div class="bg-white p-6 rounded-lg shadow-md text-center">
                    <img src="https://images.unsplash.com/photo-1524178232363-1fb2b075b655?w=400&h=300&fit=crop" alt="Faculty" class="w-full h-40 object-cover rounded-lg mb-4">
                    <h3 class="text-3xl font-bold text-gray-900 mb-2">800+</h3>
                    <p class="text-gray-600">Expert Faculty</p>
                </div>
                <div class="bg-white p-6 rounded-lg shadow-md text-center">
                    <img src="https://images.unsplash.com/photo-1523050854058-8df90110c9f1?w=400&h=300&fit=crop" alt="Graduates" class="w-full h-40 object-cover rounded-lg mb-4">
                    <h3 class="text-3xl font-bold text-gray-900 mb-2">25,000+</h3>
                    <p class="text-gray-600">Successful Graduates</p>
                </div>
                <div class="bg-white p-6 rounded-lg shadow-md text-center">
                    <img src="https://images.unsplash.com/photo-1513258496099-48168024aec0?w=400&h=300&fit=crop" alt="Programs" class="w-full h-40 object-cover rounded-lg mb-4">
                    <h3 class="text-3xl font-bold text-gray-900 mb-2">100+</h3>
                    <p class="text-gray-600">Academic Programs</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Portal Access Section -->
    <section id="portal" class="py-16 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12">
                <h2 class="text-4xl font-bold text-gray-900 mb-4">Access Your Portal</h2>
                <p class="text-gray-600 max-w-2xl mx-auto">Choose your portal to access personalized dashboard, academic records, and university services.</p>
            </div>

            <div class="grid md:grid-cols-3 gap-8 max-w-5xl mx-auto">
                <!-- Student Portal -->
                <div class="bg-gradient-to-br from-blue-50 to-blue-100 rounded-lg shadow-lg p-8 transform hover:scale-105 transition-all duration-300 border border-blue-200">
                    <div class="text-center mb-6">
                        <div class="w-16 h-16 bg-blue-600 rounded-full flex items-center justify-center mx-auto mb-4 shadow-lg">
                            <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-800 mb-2">Student Portal</h3>
                        <p class="text-gray-600 mb-6">Access your courses, check results, register for new semester, and manage your academic profile</p>
                        <div class="text-sm text-blue-700 mb-4">
                            <p>✓ Course Registration</p>
                            <p>✓ Academic Results</p>
                            <p>✓ Payment History</p>
                        </div>
                    </div>
                    <a href="auth/login.php?role=student" class="block w-full bg-blue-600 text-white text-center py-3 rounded-lg font-semibold hover:bg-blue-700 transition-colors shadow-md">
                        Student Login
                    </a>
                </div>

                <!-- Staff Portal -->
                <div class="bg-gradient-to-br from-nigeria-green/10 to-green-100 rounded-lg shadow-lg p-8 transform hover:scale-105 transition-all duration-300 border border-green-200">
                    <div class="text-center mb-6">
                        <div class="w-16 h-16 bg-nigeria-green rounded-full flex items-center justify-center mx-auto mb-4 shadow-lg">
                            <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-800 mb-2">Staff Portal</h3>
                        <p class="text-gray-600 mb-6">Manage courses, upload grades, track attendance, and access student information</p>
                        <div class="text-sm text-green-700 mb-4">
                            <p>✓ Grade Management</p>
                            <p>✓ Course Allocation</p>
                            <p>✓ Student Analytics</p>
                        </div>
                    </div>
                    <a href="auth/login.php?role=staff" class="block w-full bg-nigeria-green text-white text-center py-3 rounded-lg font-semibold hover:bg-green-700 transition-colors shadow-md">
                        Staff Login
                    </a>
                </div>

                <!-- Admin Portal -->
                <div class="bg-gradient-to-br from-red-50 to-red-100 rounded-lg shadow-lg p-8 transform hover:scale-105 transition-all duration-300 border border-red-200">
                    <div class="text-center mb-6">
                        <div class="w-16 h-16 bg-red-600 rounded-full flex items-center justify-center mx-auto mb-4 shadow-lg">
                            <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-800 mb-2">Admin Portal</h3>
                        <p class="text-gray-600 mb-6">System administration, user management, and comprehensive reporting dashboard</p>
                        <div class="text-sm text-red-700 mb-4">
                            <p>✓ User Management</p>
                            <p>✓ System Reports</p>
                            <p>✓ Payment Verification</p>
                        </div>
                    </div>
                    <a href="auth/login.php?role=admin" class="block w-full bg-red-600 text-white text-center py-3 rounded-lg font-semibold hover:bg-red-700 transition-colors shadow-md">
                        Admin Login
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section id="about" class="py-16 bg-gray-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <h2 class="text-4xl font-bold text-gray-900 mb-4">About Nigerian University</h2>
            <p class="text-gray-600 mb-12 max-w-2xl">More than just a place to earn a degree - it's where you discover your potential and shape Nigeria's future.</p>
            <div class="grid md:grid-cols-2 gap-12 items-start">
                <div>
                    <p class="text-gray-700 mb-6">We pride ourselves on creating an inclusive and supportive environment where students from all backgrounds can thrive academically, socially, and personally. Since our establishment in 1960, we have been at the forefront of educational excellence in Nigeria.</p>
                    <p class="text-gray-700 mb-6">Our commitment to academic excellence, research innovation, and community service has made us a leading institution in West Africa. Join thousands of alumni who are making a difference across Nigeria and beyond.</p>
                    <a href="#portal" class="bg-nigeria-green text-white px-8 py-3 rounded-md hover:bg-green-700 transition">
                        Join Our Community
                    </a>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="bg-white p-6 rounded-lg shadow-md">
                        <img src="https://images.unsplash.com/photo-1522202176988-66273c2fd55f?w=300&h=200&fit=crop" alt="Innovation" class="w-full h-32 object-cover rounded-lg mb-4">
                        <h3 class="font-semibold text-gray-900 mb-2">🎯 Innovation Hub</h3>
                    </div>
                    <div class="bg-white p-6 rounded-lg shadow-md">
                        <img src="https://images.unsplash.com/photo-1517048676732-d65bc937f952?w=300&h=200&fit=crop" alt="Collaboration" class="w-full h-32 object-cover rounded-lg mb-4">
                        <h3 class="font-semibold text-gray-900 mb-2">🤝 Collaboration</h3>
                    </div>
                    <div class="bg-white p-6 rounded-lg shadow-md">
                        <img src="https://images.unsplash.com/photo-1519389950473-47ba0277781c?w=300&h=200&fit=crop" alt="Research" class="w-full h-32 object-cover rounded-lg mb-4">
                        <h3 class="font-semibold text-gray-900 mb-2">🔬 Research Excellence</h3>
                    </div>
                    <div class="bg-white p-6 rounded-lg shadow-md">
                        <img src="https://images.unsplash.com/photo-1531482615713-2afd69097998?w=300&h=200&fit=crop" alt="Leadership" class="w-full h-32 object-cover rounded-lg mb-4">
                        <h3 class="font-semibold text-gray-900 mb-2">👑 Leadership Development</h3>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Campus Life -->
    <section class="py-16 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid md:grid-cols-2 gap-12 items-center">
                <div>
                    <img src="https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?w=800&h=600&fit=crop" alt="Campus Building" class="rounded-lg shadow-xl">
                </div>
                <div>
                    <h2 class="text-4xl font-bold text-gray-900 mb-6">Student Experience</h2>
                    <div class="space-y-4 mb-8">
                        <div class="flex items-center space-x-3">
                            <div class="w-2 h-2 bg-nigeria-green rounded-full"></div>
                            <p class="text-gray-600">Modern campus facilities and technology</p>
                        </div>
                        <div class="flex items-center space-x-3">
                            <div class="w-2 h-2 bg-nigeria-green rounded-full"></div>
                            <p class="text-gray-600">Active student organizations and clubs</p>
                        </div>
                        <div class="flex items-center space-x-3">
                            <div class="w-2 h-2 bg-nigeria-green rounded-full"></div>
                            <p class="text-gray-600">Career guidance and job placement support</p>
                        </div>
                        <div class="flex items-center space-x-3">
                            <div class="w-2 h-2 bg-nigeria-green rounded-full"></div>
                            <p class="text-gray-600">Scholarship and financial aid programs</p>
                        </div>
                    </div>
                    <p class="text-gray-700 mb-6">Experience vibrant campus life with state-of-the-art facilities, diverse student communities, and endless opportunities for personal and professional growth.</p>
                    <a href="#portal" class="bg-nigeria-green text-white px-8 py-3 rounded-md hover:bg-green-700 transition">
                        Explore Opportunities
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-nigeria-dark text-white py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid md:grid-cols-4 gap-8">
                <div>
                    <div class="flex items-center space-x-2 mb-4">
                        <div class="w-8 h-8 bg-nigeria-green rounded-full flex items-center justify-center">
                            <span class="text-white text-xs font-bold">NU</span>
                        </div>
                        <span class="font-semibold">Nigerian University</span>
                    </div>
                    <h3 class="text-xl font-bold mb-4">Empowering Minds<br>Building Futures</h3>
                    <p class="text-gray-300 text-sm mb-4">Excellence in education since 1960. Shaping leaders, fostering innovation, and building a better Nigeria through quality education.</p>
                    <p class="text-gray-300 text-sm">📧 info@nigerianuniversity.edu.ng</p>
                </div>
                <div>
                    <h4 class="font-semibold mb-4">Quick Links</h4>
                    <ul class="space-y-2 text-gray-300 text-sm">
                        <li><a href="#home" class="hover:text-white">Home</a></li>
                        <li><a href="#about" class="hover:text-white">About Us</a></li>
                        <li><a href="#academics" class="hover:text-white">Academics</a></li>
                        <li><a href="#portal" class="hover:text-white">Student Portal</a></li>
                    </ul>
                </div>
                <div>
                    <h4 class="font-semibold mb-4">Academic</h4>
                    <ul class="space-y-2 text-gray-300 text-sm">
                        <li><a href="#" class="hover:text-white">Undergraduate</a></li>
                        <li><a href="#" class="hover:text-white">Postgraduate</a></li>
                        <li><a href="#" class="hover:text-white">Research</a></li>
                        <li><a href="#" class="hover:text-white">Library</a></li>
                        <li><a href="#" class="hover:text-white">Online Learning</a></li>
                    </ul>
                </div>
                <div>
                    <h4 class="font-semibold mb-4">Support</h4>
                    <ul class="space-y-2 text-gray-300 text-sm">
                        <li><a href="#" class="hover:text-white">Student Services</a></li>
                        <li><a href="#" class="hover:text-white">IT Support</a></li>
                        <li><a href="#" class="hover:text-white">Academic Advising</a></li>
                        <li><a href="#" class="hover:text-white">Contact Us</a></li>
                    </ul>
                </div>
            </div>
            <div class="border-t border-gray-700 mt-8 pt-8 flex flex-col md:flex-row justify-between items-center text-sm text-gray-300">
                <p>&copy; <?php echo date('Y'); ?> Nigerian University Portal. All Rights Reserved</p>
                <div class="flex space-x-4 mt-4 md:mt-0">
                    <a href="#" class="hover:text-white">Privacy Policy</a>
                    <a href="#" class="hover:text-white">Terms & Conditions</a>
                    <a href="#" class="hover:text-white">Contact</a>
                </div>
            </div>
        </div>
    </footer>

    <!-- Smooth Scrolling Script -->
    <script>
        // Smooth scrolling for navigation links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Add scroll effect to navigation
        window.addEventListener('scroll', function() {
            const nav = document.querySelector('nav');
            if (window.scrollY > 100) {
                nav.classList.add('bg-white/95', 'backdrop-blur-sm');
            } else {
                nav.classList.remove('bg-white/95', 'backdrop-blur-sm');
            }
        });
    </script>
</body>
</html>