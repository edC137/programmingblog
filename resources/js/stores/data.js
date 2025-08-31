            export default function uiStore() {
                return {
                    scrolled: false,
                    mobileMenuOpen: false,

                    init() {
                        this.handleScroll();
                        window.addEventListener("scroll", () => this.handleScroll());
                    },
                };
            }
