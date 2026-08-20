{{-- Shared "manage campaign" action-sheet, opened from the three-dot
     button on any campaign card (brand/campaigns/index.blade.php). One
     sheet reused for every card rather than one per campaign — the
     trigger click handler below (in the script block at the bottom of
     that page) reads the clicked card's data-campaign-* attributes and
     repoints this sheet's Edit link / Activate-Deactivate / Delete
     actions at that campaign each time it opens. --}}
<div id="menu-campaign-edit" class="menu menu-box-bottom rounded-m" data-menu-height="325">
    <div class="menu-title">
        <p class="color-highlight" id="campaign-edit-sheet-name">Campaign</p>
        <h1 class="font-20">Manage Campaign</h1>

        <a href="#" class="close-menu">
            <ion-icon name="close-circle"></ion-icon>
        </a>
    </div>

    <div class="content mt-0">
        <div class="list-group list-custom-small list-menu mb-3">
            <a href="#" id="campaign-edit-link">
                <ion-icon name="create" class="gradient-blue color-white"></ion-icon>
                <span>Edit Campaign</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>

            <a href="#" id="campaign-edit-toggle-status">
                <ion-icon name="power" class="gradient-orange color-white"></ion-icon>
                <span id="campaign-edit-toggle-label">Deactivate</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>

            <a href="#" id="campaign-edit-delete">
                <ion-icon name="trash" class="gradient-red color-white"></ion-icon>
                <span>Delete Campaign</span>
                <ion-icon name="chevron-forward"></ion-icon>
            </a>
        </div>
    </div>
</div>
