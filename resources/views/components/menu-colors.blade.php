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

    .appearance-segmented a i {
        display: block;
        font-size: 16px;
        margin-bottom: 3px;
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

    .accent-swatch-grid a i {
        opacity: 0;
        transform: scale(.5);
        transition: all 150ms ease;
    }

    .accent-swatch-grid a.active {
        box-shadow: 0 0 0 3px rgba(120, 120, 128, .25), 0 2px 6px rgba(0, 0, 0, .15);
    }

    .accent-swatch-grid a.active i {
        opacity: 1;
        transform: scale(1);
    }
</style>

    <div class="menu-title">
        <p class="color-highlight">Personalize</p>
        <h1 class="font-24">Theme</h1>

        <a href="#" class="close-menu">
            <i class="fa fa-times-circle"></i>
        </a>
    </div>

    <div class="content mt-0 mb-0">

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Appearance</p>

        <div class="appearance-segmented mb-4">
            <a href="#" data-set-theme-mode="auto">
                <i class="fa fa-adjust"></i> Auto
            </a>
            <a href="#" data-set-theme-mode="light">
                <i class="fa fa-sun"></i> Light
            </a>
            <a href="#" data-set-theme-mode="dark">
                <i class="fa fa-moon"></i> Dark
            </a>
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Accent Color</p>

        <div class="accent-swatch-grid mb-3">
            <a href="#" data-set-accent="blue"   style="background-color:#007AFF"><i class="fa fa-check"></i></a>
            <a href="#" data-set-accent="purple" style="background-color:#AF52DE"><i class="fa fa-check"></i></a>
            <a href="#" data-set-accent="pink"   style="background-color:#FF2D55"><i class="fa fa-check"></i></a>
            <a href="#" data-set-accent="red"    style="background-color:#FF3B30"><i class="fa fa-check"></i></a>
            <a href="#" data-set-accent="orange" style="background-color:#FF9500"><i class="fa fa-check"></i></a>
            <a href="#" data-set-accent="yellow" style="background-color:#FFCC00"><i class="fa fa-check"></i></a>
            <a href="#" data-set-accent="green"  style="background-color:#34C759"><i class="fa fa-check"></i></a>
            <a href="#" data-set-accent="teal"   style="background-color:#5AC8FA"><i class="fa fa-check"></i></a>
            <a href="#" data-set-accent="indigo" style="background-color:#5856D6"><i class="fa fa-check"></i></a>
            <a href="#" data-set-accent="gray"   style="background-color:#8E8E93"><i class="fa fa-check"></i></a>
        </div>

    </div>
