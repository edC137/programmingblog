<header data-header class="sticky top-0 z-50 bg-gray-800/80 backdrop-blur-sm">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-20">

            {{-- Logo --}}
            <div class="flex-shrink-0">
                <a href="/" class="flex items-center space-x-2 text-gray-200 hover:text-gray-400">
                    <span class="w-6 h-6 flex items-center justify-center shadow-lg relative">
                        {!! app_svg('logo', 'w-6 h-6 absolute text-green-300') !!}
                    </span>
                    <span class="font-bold text-xl">Logo</span>
                </a>
            </div>

            {{-- Desktop Navigation --}}
            <nav data-nav-container class="hidden md:flex justify-center flex-1" aria-label="Main Navigation">
                <div class="relative flex items-center space-x-2">
                    <x-nav-link href="/" :active="request()->is('/')">Home</x-nav-link>
                    <x-nav-link href="/about" :active="request()->is('about')">About</x-nav-link>
                    <x-nav-link href="/contact" :active="request()->is('contact')">Contact</x-nav-link>
                    <div data-active-pill class="absolute h-8 bg-gray-900 rounded-full -z-10 top-1/2 -translate-y-1/2">
                    </div>
                </div>
            </nav>

            {{-- Mobile Menu Button --}}
            <div class="md:hidden">
                <button data-menu-button type="button"
                    class="p-2 rounded-md text-gray-300 hover:text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-white"
                    aria-controls="mobile-menu" aria-expanded="false" aria-label="Open main menu">
                    <svg data-hamburger-icon class="block h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 6h16M4 12h16m-7 6h7" />
                    </svg>
                    <svg data-close-icon class="hidden h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Mobile Menu --}}
    {{-- This line has been updated with positioning and background classes --}}
    <div data-mobile-menu
        class="hidden md:hidden absolute top-[5rem] left-0 w-full bg-gray-800 border-t border-gray-700">
        <div class="px-2 pt-2 pb-3 space-y-1 sm:px-3">
            <x-nav-link href="/" :active="request()->is('/')" type="mobile">Home</x-nav-link>
            <x-nav-link href="/about" :active="request()->is('about')" type="mobile">About</x-nav-link>
            <x-nav-link href="/contact" :active="request()->is('contact')" type="mobile">Contact</x-nav-link>
        </div>
    </div>
</header>

@push('scripts')
@verbatim
<script>
    document.addEventListener('DOMContentLoaded', () => {

        // --- SLIDING PILL NAVIGATION (Desktop) ---
        const navContainer = document.querySelector('[data-nav-container]');
        if (navContainer) {
            const navLinks = navContainer.querySelectorAll('[data-nav-link]');
            const activePill = navContainer.querySelector('[data-active-pill]');
            const activeLink = navContainer.querySelector('[data-active-link]');

            gsap.set(activePill, { autoAlpha: 0 }); // Start with the pill hidden

            // This function's only job is to move the pill to a target link
            const movePillTo = (target) => {
                gsap.to(activePill, {
                    width: target.offsetWidth,
                    x: target.offsetLeft,
                    autoAlpha: 1, // Always ensure the pill is visible when moving
                    duration: 0.4,
                    ease: 'M0,0 C0.126,0.382 0.282,0.674 0.44,0.822 0.632,1.002 0.818,1.002 1,1',
                });
            };

            // This function sets the initial state without animation
            const setInitialPillState = () => {
                if (activeLink) {
                    gsap.set(activePill, {
                        width: activeLink.offsetWidth,
                        x: activeLink.offsetLeft,
                        autoAlpha: 1,
                    });
                }
            };

            // --- Event Listeners (Corrected Logic) ---

            // On hover, always move the pill to the hovered link
            navLinks.forEach(link => {
                link.addEventListener('mouseenter', () => movePillTo(link));
            });

            // When the mouse leaves the entire navigation area...
            navContainer.addEventListener('mouseleave', () => {
                // ...check if there is an active link to return to.
                if (activeLink) {
                    movePillTo(activeLink); // Animate back to active
                } else {
                    gsap.to(activePill, { autoAlpha: 0, duration: 0.2 }); // Otherwise, hide the pill
                }
            });

            // Set initial state after page loads and on resize
            window.addEventListener('load', setInitialPillState);
            window.addEventListener('resize', setInitialPillState);
        }

        // --- MOBILE MENU TOGGLE (Unchanged) ---
        const header = document.querySelector('[data-header]');
        const menuButton = document.querySelector('[data-menu-button]');
        const mobileMenu = document.querySelector('[data-mobile-menu]');
        const hamburgerIcon = document.querySelector('[data-hamburger-icon]');
        const closeIcon = document.querySelector('[data-close-icon]');

        if (!header || !menuButton || !mobileMenu || !hamburgerIcon || !closeIcon) {
            return;
        }
        let isMenuOpen = false;
        const focusableElements = mobileMenu.querySelectorAll('a[href], button');
        const firstFocusableElement = focusableElements[0];
        const lastFocusableElement = focusableElements[focusableElements.length - 1];
        gsap.set(mobileMenu, { autoAlpha: 0, y: -20 });
        gsap.set(mobileMenu.children, { autoAlpha: 0 });
        const menuTimeline = gsap.timeline({
            paused: true,
            onReverseComplete: () => mobileMenu.classList.add('hidden'),
        });
        menuTimeline.to(mobileMenu, {
            autoAlpha: 1, y: 0,
            duration: 0.3,
            ease: 'power2.out',
            onStart: () => mobileMenu.classList.remove('hidden'),
        })
            .to(mobileMenu.children, {
                autoAlpha: 1,
                stagger: 0.05,
                duration: 0.2,
            }, "-=0.2");
        menuButton.addEventListener('click', () => { isMenuOpen = !isMenuOpen; toggleMenu(isMenuOpen); });
        document.addEventListener('click', (e) => { if (isMenuOpen && !header.contains(e.target)) { toggleMenu(false); } });
        document.addEventListener('keydown', (e) => { if (!isMenuOpen) return; if (e.key === 'Escape') { toggleMenu(false); } if (e.key === 'Tab') { if (e.shiftKey) { if (document.activeElement === firstFocusableElement) { e.preventDefault(); lastFocusableElement.focus(); } } else { if (document.activeElement === lastFocusableElement) { e.preventDefault(); firstFocusableElement.focus(); } } } });
        function toggleMenu(open) { isMenuOpen = open; menuButton.setAttribute('aria-expanded', isMenuOpen); hamburgerIcon.classList.toggle('hidden', isMenuOpen); closeIcon.classList.toggle('hidden', !isMenuOpen); if (isMenuOpen) { menuTimeline.play(); setTimeout(() => firstFocusableElement.focus(), 300); } else { menuTimeline.reverse(); } }
    });
</script>
@endverbatim
@endpush