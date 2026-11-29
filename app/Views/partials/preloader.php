<!-- MYSLIP Preloader -->
<div id="appPreloader" class="app-preloader" aria-hidden="true">
    <div class="preloader-backdrop"></div>
    <div class="preloader-content">
        <div class="preloader-logo-wrapper">
            <!-- Animated outer glowing ring -->
            <div class="preloader-glow-ring"></div>
            <!-- Preloader image -->
            <img src="<?= asset('images/preloader.gif') ?>?v=<?= time() ?>" 
                 onerror="this.src='<?= asset('images/preloader.jpg') ?>'"
                 alt="MYSLIP Loading..." 
                 class="preloader-logo-img">
        </div>
        <div class="preloader-progress-track">
            <div class="preloader-progress-bar"></div>
        </div>
    </div>
</div>

<style>
/* Preloader Critical Overlay CSS */
.app-preloader {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    z-index: 9999999;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: #030712; /* Rich dark deep tone matching image background */
    opacity: 1;
    visibility: visible;
    transition: opacity 0.4s cubic-bezier(0.4, 0, 0.2, 1), visibility 0.4s ease;
    user-select: none;
    -webkit-user-select: none;
    pointer-events: all;
}

.app-preloader.fade-out {
    opacity: 0 !important;
    visibility: hidden !important;
    pointer-events: none !important;
}

.preloader-content {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    position: relative;
    z-index: 2;
}

.preloader-logo-wrapper {
    position: relative;
    width: 150px;
    height: 150px;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* Pulsing outer cyan/blue halo */
.preloader-glow-ring {
    position: absolute;
    width: 154px;
    height: 154px;
    border-radius: 50%;
    border: 2px solid transparent;
    border-top-color: #38bdf8;
    border-right-color: #0284c7;
    animation: preloader-spin 1.4s linear infinite;
    filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.75));
}

.preloader-glow-ring::after {
    content: '';
    position: absolute;
    top: -6px;
    left: -6px;
    right: -6px;
    bottom: -6px;
    border-radius: 50%;
    border: 1px dashed rgba(56, 189, 248, 0.35);
    animation: preloader-spin-reverse 2.2s linear infinite;
}

.preloader-logo-img {
    width: 136px;
    height: 136px;
    object-fit: contain;
    border-radius: 50%;
    animation: preloader-pulse 2s ease-in-out infinite;
    box-shadow: 0 0 35px rgba(2, 132, 199, 0.4);
    display: block;
}

.preloader-progress-track {
    width: 130px;
    height: 3px;
    background: rgba(255, 255, 255, 0.08);
    border-radius: 999px;
    overflow: hidden;
    margin-top: 20px;
    position: relative;
}

.preloader-progress-bar {
    width: 45%;
    height: 100%;
    background: linear-gradient(90deg, #0284c7, #38bdf8, #67e8f9);
    border-radius: 999px;
    animation: preloader-bar-slide 1.2s ease-in-out infinite alternate;
    box-shadow: 0 0 10px #38bdf8;
}

@keyframes preloader-spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

@keyframes preloader-spin-reverse {
    0% { transform: rotate(360deg); }
    100% { transform: rotate(0deg); }
}

@keyframes preloader-pulse {
    0%, 100% {
        transform: scale(1);
        filter: drop-shadow(0 0 15px rgba(56, 189, 248, 0.5));
    }
    50% {
        transform: scale(1.035);
        filter: drop-shadow(0 0 28px rgba(56, 189, 248, 0.85));
    }
}

@keyframes preloader-bar-slide {
    0% { transform: translateX(-60%); }
    100% { transform: translateX(180%); }
}
</style>

<script>
(function() {
    function dismissPreloader() {
        const preloader = document.getElementById('appPreloader');
        if (!preloader || preloader.classList.contains('fade-out')) return;
        preloader.classList.add('fade-out');
        setTimeout(function() {
            if (preloader && preloader.parentNode) {
                preloader.style.display = 'none';
            }
        }, 450);
    }

    if (document.readyState === 'complete') {
        setTimeout(dismissPreloader, 150);
    } else {
        window.addEventListener('load', function() {
            setTimeout(dismissPreloader, 150);
        });
    }

    // Safety fallback: maximum 2s wait so user is never locked out on slow networks
    setTimeout(dismissPreloader, 2000);
})();
</script>
