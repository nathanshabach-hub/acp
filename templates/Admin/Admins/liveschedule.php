<div class="content-wrapper admin-dashboard">
    <section class="content-header">
        <ol class="breadcrumb">
            <li><?= $this->Html->link('Home', ['action' => 'dashboard']) ?></li>
            <li class="active">Live Schedule</li>
        </ol>
        <h1>Live Schedule</h1>
    </section>
    <section class="content">
        <div class="row">
            <div class="col-xs-12">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title">Auto-refreshing venue panels</h3>
                        <div class="box-tools pull-right">
                            <span id="live-schedule-status" class="label label-default">Loading...</span>
                        </div>
                    </div>
                    <div class="box-body">
                        <p class="text-muted" style="margin-bottom: 12px;">
                            Refreshes every <?= (int)$refreshSeconds ?> seconds. Shows current, upcoming, and recently completed entries by venue.
                        </p>
                        <div id="live-schedule-grid" class="live-schedule-grid"></div>
                        <div id="live-schedule-completed-wrap" class="live-schedule-completed-wrap" style="display:none;">
                            <div class="live-schedule-section-divider"></div>
                            <h4 class="live-schedule-section-title">Completed events</h4>
                            <div id="live-schedule-completed-grid" class="live-schedule-grid"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<style>
.live-schedule-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}
@media (max-width: 991px) {
    .live-schedule-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 767px) {
    .live-schedule-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
.live-schedule-grid > .alert {
    grid-column: 1 / -1;
}
.live-schedule-panel {
    border: 1px solid #d2d6de;
    border-radius: 4px;
    background: #fff;
}
.live-schedule-panel-header {
    background: #1f2d3d;
    color: #fff;
    padding: 8px 10px;
    font-weight: 600;
}
.live-schedule-panel-list {
    list-style: none;
    margin: 0;
    padding: 0;
}
.live-schedule-panel-item {
    border-top: 1px solid #f1f1f1;
    padding: 8px 10px;
}
.live-schedule-panel-item.current {
    background: #e8f4ff;
    border-left: 4px solid #3c8dbc;
}
.live-schedule-panel-item.complete {
    background: #e5f5e9;
    border-left: 4px solid #23843b;
}
.live-schedule-section-divider {
    border-top: 2px solid #64748b;
    margin: 18px 0 12px;
}
.live-schedule-section-title {
    margin: 0 0 10px;
    font-weight: 700;
    color: #334155;
}
.live-schedule-complete {
    color: #185b2a;
    font-weight: 600;
}
.live-schedule-meta {
    color: #666;
    font-size: 12px;
}
</style>

<script type="text/javascript">
(function () {
    var feedUrl = <?= json_encode((string)$feedUrl) ?>;
    var refreshMs = <?= (int)$refreshSeconds * 1000 ?>;
    var grid = $('#live-schedule-grid');
    var completedWrap = $('#live-schedule-completed-wrap');
    var completedGrid = $('#live-schedule-completed-grid');
    var status = $('#live-schedule-status');

    function esc(value) {
        return $('<div>').text(value || '').html();
    }

    function renderRoomPanels(rooms) {
        var html = '';
        rooms.forEach(function (room) {
            html += '<div class="live-schedule-panel">';
            html += '<div class="live-schedule-panel-header">' + esc(room.roomName || 'Room') + '</div>';
            var entries = Array.isArray(room.entries) ? room.entries : [];
            if (entries.length === 0) {
                html += '<div class="live-schedule-panel-item"><span class="live-schedule-meta">No scheduled entries to show.</span></div>';
            } else {
                html += '<ul class="live-schedule-panel-list">';
                entries.forEach(function (entry) {
                    var entryState = entry.isComplete ? ' complete' : (entry.isCurrent ? ' current' : '');
                    html += '<li class="live-schedule-panel-item' + entryState + '">';
                    html += '<div><strong>' + esc(entry.event || 'Event') + '</strong></div>';
                    html += '<div>' + esc(entry.match || '') + '</div>';
                    html += '<div class="live-schedule-meta">' + esc(entry.timeRange || '');
                    if (entry.isComplete) {
                        html += ' • <span class="live-schedule-complete">Complete</span>';
                        if (entry.winner) {
                            html += ' • Winner: ' + esc(entry.winner);
                        }
                    } else if (entry.isCurrent) {
                        html += ' • LIVE NOW';
                    }
                    html += '</div>';
                    html += '</li>';
                });
                html += '</ul>';
            }
            html += '</div>';
        });
        return html;
    }

    function render(payload) {
        var rooms = Array.isArray(payload.rooms) ? payload.rooms : [];
        if (rooms.length === 0) {
            grid.html('<div class="alert alert-info" style="margin:0;">No venues found for the selected season.</div>');
            completedWrap.hide();
            return;
        }

        var activeRooms = [];
        var completedRooms = [];
        rooms.forEach(function (room) {
            var entries = Array.isArray(room.entries) ? room.entries : [];
            var active = entries.filter(function (entry) { return !entry.isComplete; });
            var completed = entries.filter(function (entry) { return entry.isComplete; });
            if (active.length > 0) {
                activeRooms.push({ roomName: room.roomName, entries: active });
            }
            if (completed.length > 0) {
                completedRooms.push({ roomName: room.roomName, entries: completed });
            }
        });

        if (activeRooms.length === 0) {
            grid.html('<div class="alert alert-info" style="margin:0;">No current or upcoming entries right now.</div>');
        } else {
            grid.html(renderRoomPanels(activeRooms));
        }

        if (completedRooms.length === 0) {
            completedWrap.hide();
            completedGrid.html('');
        } else {
            completedGrid.html(renderRoomPanels(completedRooms));
            completedWrap.show();
        }
    }

    function load() {
        $.getJSON(feedUrl)
            .done(function (payload) {
                render(payload);
                status.removeClass('label-danger').addClass('label-success').text('Updated ' + new Date().toLocaleTimeString());
            })
            .fail(function (xhr) {
                var message = 'Live schedule update failed.';
                if (xhr.responseJSON && xhr.responseJSON.error) {
                    message = xhr.responseJSON.error;
                }
                grid.html('<div class="alert alert-warning" style="margin:0;">' + esc(message) + '</div>');
                status.removeClass('label-success').addClass('label-danger').text('Update failed');
            });
    }

    load();
    setInterval(load, refreshMs);
})();
</script>
