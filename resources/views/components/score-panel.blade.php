@once
    <style @if($nonce) nonce="{{ $nonce }}" @endif>{!! $css !!}</style>
@endonce

<section class="tmz" id="{{ $uid }}" data-tmz>
    @if (empty($panels))
        <p class="tmz-empty">Not analyzed yet. Run <code>$model->analyzeSeo()</code> or pass <code>:analyze="true"</code>.</p>
    @else
        <header class="tmz-head">
            <div class="tmz-title">
                <strong>Triomize score</strong>
                @if ($average !== null)<span class="tmz-avg">avg {{ $average }}</span>@endif
                @if ($scoredAt)<span class="tmz-muted">scored {{ $scoredAt }}</span>@endif
            </div>
            @if ($reanalyzeUrl)
                <button type="button" class="tmz-btn" data-tmz-reanalyze="{{ $reanalyzeUrl }}">Re-analyze</button>
            @endif
        </header>

        <div class="tmz-tabs" role="tablist">
            @foreach ($panels as $key => $panel)
                <button type="button" role="tab" class="tmz-tab tmz-{{ $panel['grade'] }}"
                        id="{{ $uid }}-tab-{{ $key }}"
                        aria-controls="{{ $uid }}-panel-{{ $key }}"
                        aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                        data-tmz-tab="{{ $key }}">
                    <svg class="tmz-ring" viewBox="0 0 36 36" aria-hidden="true">
                        <circle class="tmz-ring-bg" cx="18" cy="18" r="15.9155" />
                        <circle class="tmz-ring-fg" cx="18" cy="18" r="15.9155" stroke-dasharray="{{ $panel['score'] }} 100" />
                    </svg>
                    <span class="tmz-num">{{ $panel['score'] }}</span>
                    <span class="tmz-label">{{ $panel['label'] }}</span>
                </button>
            @endforeach
        </div>

        @if ($details)
            @foreach ($panels as $key => $panel)
                <div class="tmz-panel" role="tabpanel" id="{{ $uid }}-panel-{{ $key }}"
                     aria-labelledby="{{ $uid }}-tab-{{ $key }}" @if (! $loop->first) hidden @endif>
                    <ul class="tmz-checks">
                        @forelse ($panel['checks'] as $row)
                            <li class="tmz-check tmz-s-{{ $row['state'] }}" @if ($row['tooltip']) title="{{ $row['tooltip'] }}" @endif>
                                <span class="tmz-dot" aria-hidden="true"></span>
                                <span class="tmz-msg">{{ $row['message'] }}</span>
                                @if ($row['state'] !== 'info')
                                    <span class="tmz-pts">{{ $row['points'] }}@if ($row['max'])/{{ $row['max'] }}@endif</span>
                                @endif
                            </li>
                        @empty
                            <li class="tmz-check tmz-s-pass"><span class="tmz-dot"></span><span class="tmz-msg">Nothing to fix.</span></li>
                        @endforelse
                    </ul>
                </div>
            @endforeach
        @endif
    @endif
</section>

@once
    <script @if($nonce) nonce="{{ $nonce }}" @endif>{!! $js !!}</script>
@endonce
