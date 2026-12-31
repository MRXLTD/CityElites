<span class="badge {{ match ($state) { 'live' => 'success', 'paused' => 'warning', 'ended' => 'danger', default => '' } }}">{{ \App\Http\Controllers\Admin\OfferController::STATES[$state] }}</span>
