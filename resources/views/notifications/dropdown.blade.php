                        <div class="notification-dropdown-header">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6 class="notification-dropdown-title">Notifications</h6>
                                    <small class="notification-dropdown-subtitle">You have {{ $unreadCount }} unread notification{{ $unreadCount != 1 ? 's' : '' }}</small>
                                </div>
                                @if($unreadCount > 0)<span class="notification-badge-new">{{ $unreadCount }} new</span>@endif
                            </div>
                        </div>
                        <div class="notification-dropdown-list">
                            @forelse($unreadNotifications as $notification)
                                @php
                                    $nd = $notification->data;
                                    $ndType = $nd['type'] ?? 'info';
                                    $ndTitle = $nd['title'] ?? ($ndType === 'test_uploaded' ? 'Test Uploaded' : 'Notification');
                                    $ndMessage = $nd['message'] ?? 'New notification';
                                    $ndUrl = ($nd['event'] ?? null) === 'work_assignment_changed' ? route('my_work.index') : ($nd['url'] ?? null);
                                    $ndIcon = ['success' => 'fe-check-circle', 'warning' => 'fe-alert-triangle', 'danger' => 'fe-x-circle', 'info' => 'fe-bell', 'test_uploaded' => 'fe-upload'][$ndType] ?? 'fe-bell';
                                    $ndColor = ['success' => '#10b981', 'warning' => '#f59e0b', 'danger' => '#ef4444', 'info' => '#3b82f6', 'test_uploaded' => '#06b6d4'][$ndType] ?? '#3b82f6';
                                @endphp
                                <a class="notification-item" href="{{ $ndUrl ?? route('notifications.index') }}" onclick="markNotificationAsRead('{{ $notification->id }}'); return true;">
                                    <div class="notification-item-icon" style="background:linear-gradient(135deg,{{ $ndColor }},{{ $ndColor }}99)"><i class="fe {{ $ndIcon }}"></i></div>
                                    <div class="notification-item-content">
                                        <h6 class="notification-item-title">{{ $ndTitle }}</h6>
                                        <p class="notification-item-message">{{ \Illuminate\Support\Str::limit($ndMessage, 80) }}</p>
                                        <small class="notification-item-time"><i class="fe fe-clock" style="font-size:.7rem"></i> {{ $notification->created_at->diffForHumans() }}</small>
                                    </div>
                                    @if(! $notification->read_at)<div class="notification-item-unread"></div>@endif
                                </a>
                            @empty
                                <div class="notification-empty">
                                    <svg viewBox="0 0 96 80" aria-hidden="true"><path d="M48,10 C34,10 26,22 26,36 C26,52 20,56 16,62 H80 C76,56 70,52 70,36 C70,22 62,10 48,10 Z" fill="none" stroke="#64748b" stroke-width="3" stroke-linejoin="round" stroke-dasharray="5 5"/><path d="M40,68 Q48,76 56,68" fill="none" stroke="#64748b" stroke-width="3" stroke-linecap="round"/><path d="M60,28 l5,5 l10,-10" fill="none" stroke="#34d399" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    <p class="notification-empty-text">You're all caught up</p>
                                    <small>No new notifications</small>
                                </div>
                            @endforelse
                        </div>
                        <div class="notification-dropdown-footer"><a href="{{ route('notifications.index') }}"><i class="fe fe-eye"></i> View all notifications</a></div>