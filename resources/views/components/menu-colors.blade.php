{{-- Appearance + accent colour picker (opened from Menu > Theme) --}}

<style>
    .appearance-segmented {
        display: flex;
        gap: 4px;
        padding: 4px;
        border-radius: 14px;
        background-color: rgba(120, 120, 128, .12);
    }

    body.theme-dark .appearance-segmented {
        background-color: rgba(120, 120, 128, .24);
    }

    .appearance-segmented a {
        flex: 1;
        text-align: center;
        padding: 10px 0;
        border-radius: 10px;
        font-size: 12px;
        font-weight: 600;
        color: inherit;
        opacity: .6;
    }

    .appearance-segmented a ion-icon {
        /* font-size does nothing on <ion-icon> — sizing is width/height
           only (Ionicons' shadow-DOM locks box-sizing:content-box,
           unaffected by font-size). The 16px here was a no-op, leaving
           the icon at its 20px default. Separately, display:block alone
           doesn't center a block-level child under text-align:center —
           that only aligns inline content — so the icon sat flush left
           instead of stacked above the centered label text. margin:0
           auto centers it now that it has the explicit width auto-margin
           centering actually needs. */
        display: block;
        width: 16px;
        height: 16px;
        margin: 0 auto 3px;
    }

    .appearance-segmented a.active {
        background-color: #fff;
        box-shadow: 0 1px 4px rgba(0, 0, 0, .15);
        opacity: 1;
    }

    body.theme-dark .appearance-segmented a.active {
        background-color: #3a3a3c;
    }

    .accent-swatch-grid {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 14px;
        justify-items: center;
    }

    .accent-swatch-grid a {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 15px;
        box-shadow: 0 2px 6px rgba(0, 0, 0, .15);
    }

    .accent-swatch-grid a ion-icon {
        opacity: 0;
        transform: scale(.5);
        transition: all 150ms ease;
    }

    .accent-swatch-grid a.active {
        box-shadow: 0 0 0 3px rgba(120, 120, 128, .25), 0 2px 6px rgba(0, 0, 0, .15);
    }

    .accent-swatch-grid a.active ion-icon {
        opacity: 1;
        transform: scale(1);
    }
</style>

    <div class="menu-title">
        <p class="color-highlight">Personalize</p>
        <h1 class="font-24">Theme</h1>

        <a href="#" class="close-menu">
            <ion-icon name="close-circle"></ion-icon>
        </a>
    </div>

    <div class="content mt-0 mb-0">

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Appearance</p>

        <div class="appearance-segmented mb-4">
            <a href="#" data-set-theme-mode="auto">
                <ion-icon name="contrast"></ion-icon> Auto
            </a>
            <a href="#" data-set-theme-mode="light">
                <ion-icon name="sunny"></ion-icon> Light
            </a>
            <a href="#" data-set-theme-mode="dark">
                <ion-icon name="moon"></ion-icon> Dark
            </a>
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Accent Color</p>

        <div class="accent-swatch-grid mb-3">
            <a href="#" data-set-accent="blue"   style="background-color:#007AFF"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="purple" style="background-color:#AF52DE"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="pink"   style="background-color:#FF2D55"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="red"    style="background-color:#FF3B30"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="orange" style="background-color:#FF9500"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="yellow" style="background-color:#FFCC00"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="green"  style="background-color:#34C759"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="teal"   style="background-color:#5AC8FA"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="indigo" style="background-color:#5856D6"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="gray"   style="background-color:#8E8E93"><ion-icon name="checkmark"></ion-icon></a>
        </div>

    </div>
