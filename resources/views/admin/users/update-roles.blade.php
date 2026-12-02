@extends('layouts.adminLayout.backendLayout')
@section('content')
@include('admin.sampling.partials.styles')
<style>
/* ══════════════ Employee Access ══════════════
   69 screens on one page. Flat, that is a wall of checkboxes with nothing to
   say where one part of the system ends and the next begins. Grouped the way
   the sidebar groups them, it is a short list of sections the admin already
   knows by name, each one openable.

   Three things carry the screen: the sections, a search that filters across
   all of them at once, and a count on every section so what is granted is
   readable without opening anything. */

#acPage{padding:22px 24px 30px}
.page-content-wrapper .page-content{padding-left:0;padding-right:0}

#acPage .sdx-note.bad{background:#fdeceb;border-color:#f3c9c6;color:#d14343}

/* ── Who this is for ── */
#acPage .ac-who{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
#acPage .ac-av{width:42px;height:42px;border-radius:50%;background:var(--gsoft);color:var(--gd);
   display:grid;place-items:center;font-size:16px;font-weight:700;flex:none}
#acPage .ac-who .nm{font-size:16px;font-weight:700;color:var(--ink);line-height:1.3}

/* ── Toolbar ── */
#acPage .ac-bar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:space-between}
#acPage .ac-bar .grow{flex:1 1 280px;min-width:220px}
#acPage .ac-bar .btns{display:flex;gap:8px;flex-wrap:wrap}

/* ── A section ── */
#acPage .ac-sec{background:#fff;border:1px solid var(--line);border-radius:var(--r);
   box-shadow:0 1px 2px rgba(20,36,28,.04);margin-bottom:12px;overflow:hidden}
#acPage .ac-sh{display:flex;align-items:center;gap:12px;padding:13px 18px;cursor:pointer;
   background:#fbfcfb;border-bottom:1px solid transparent;transition:background-color .15s}
#acPage .ac-sh:hover{background:#f4f6f5}
#acPage .ac-sec.open .ac-sh{border-bottom-color:var(--line)}
#acPage .ac-sh .ix{width:30px;height:30px;border-radius:8px;background:var(--gsoft);color:var(--gd);
   display:grid;place-items:center;font-size:13px;flex:none}
#acPage .ac-sh .t{font-size:14px;font-weight:700;color:var(--ink);flex:1 1 auto}
#acPage .ac-sh .caret{color:var(--muted);font-size:13px;transition:transform .18s}
#acPage .ac-sec.open .ac-sh .caret{transform:rotate(90deg)}
#acPage .ac-sb{display:none}
#acPage .ac-sec.open .ac-sb{display:block}

/* ── The rows ── */
#acPage table.ac-table{width:100%;border-collapse:separate;border-spacing:0;margin:0}
#acPage table.ac-table th{background:#f4f6f5;font-size:10.5px;font-weight:700;letter-spacing:.4px;
   text-transform:uppercase;color:var(--muted);padding:8px 14px;border-bottom:1px solid var(--line);
   border-right:1px solid var(--line);text-align:left;white-space:nowrap}
#acPage table.ac-table th:last-child{border-right:none}
#acPage table.ac-table th.c{text-align:center;width:88px}
#acPage table.ac-table td{padding:9px 14px;border-bottom:1px solid var(--line2);
   border-right:1px solid var(--line2);font-size:13px;vertical-align:middle}
#acPage table.ac-table td:last-child{border-right:none}
#acPage table.ac-table tr:last-child td{border-bottom:none}
#acPage table.ac-table tr:hover td{background:var(--gsoft2)}
#acPage table.ac-table td.c{text-align:center}
#acPage .ac-name{font-weight:600;color:var(--ink)}
#acPage .ac-dash{color:#cbd4cf}

/* A checkbox you can actually hit, and see at a glance. */
#acPage .ac-box{display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;
   border:1.6px solid var(--line);border-radius:6px;cursor:pointer;background:#fff;
   transition:background-color .12s,border-color .12s}
#acPage .ac-box input{position:absolute;opacity:0;width:0;height:0}
#acPage .ac-box i{font-size:11px;color:#fff;opacity:0;transition:opacity .12s}
#acPage .ac-box.on{background:var(--g);border-color:var(--g)}
#acPage .ac-box.on i{opacity:1}
#acPage .ac-box:hover{border-color:var(--g)}

/* Extra permissions: named rights that are not view / edit / delete. */
#acPage .ac-extras{display:flex;gap:6px;flex-wrap:wrap}
#acPage .ac-extra{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:30px;
   font-size:11px;font-weight:600;background:#f4f6f5;border:1.4px solid var(--line);color:var(--muted);
   cursor:pointer;white-space:nowrap;transition:background-color .12s,color .12s,border-color .12s}
#acPage .ac-extra input{position:absolute;opacity:0;width:0;height:0}
#acPage .ac-extra.on{background:var(--violetS);border-color:#ddd2fb;color:var(--violet)}

/* ── Status access ── */
#acPage .ac-status{display:grid;grid-template-columns:repeat(2,1fr);gap:16px 20px}
@media(max-width:900px){#acPage .ac-status{grid-template-columns:1fr}}

#acPage .ac-empty{padding:30px;text-align:center;color:var(--muted);font-size:13px;display:none}

@media(max-width:900px){
   #acPage{padding:16px}
   #acPage .sdx-head{flex-direction:column}
}
</style>
<?php
    $initials = strtoupper(mb_substr(trim($userinfo['name']), 0, 1));
    $totalModules = 0;
    foreach ($groups as $g) { $totalModules += count($g['modules']); }
?>
<div class="page-content-wrapper">
    <div class="page-content">
        <div class="sdx" id="acPage">

            <div class="sdx-head">
                <div>
                    <h1>Employee Access</h1>
                    <div class="sdx-meta">
                        Which screens this employee may open, and what they may do on each.
                        Sections are the same ones as the sidebar.
                    </div>
                </div>
                <div class="sdx-tools">
                    <a class="sdx-btn ghost sm" href="{{url('/admin/users')}}">Back to employees</a>
                </div>
            </div>

            @if(Session::has('flash_message_success'))
                <div class="sdx-note ok">{!! session('flash_message_success') !!}</div>
            @endif
            @if(Session::has('flash_message_error'))
                <div class="sdx-note bad">{!! session('flash_message_error') !!}</div>
            @endif

            <form id="subadminForm" method="post" action="{{ url('admin/update-role/'.$userid) }}">
                @csrf

                <div class="sdx-card">
                    <div class="sdx-cb">
                        <div class="ac-who">
                            <div class="ac-av">{{$initials}}</div>
                            <div>
                                <div class="nm">{{$userinfo['name']}}</div>
                                <div class="sdx-hint">
                                    {{$userinfo['email']}}
                                    @if(!empty($userinfo['mobile'])) · {{$userinfo['mobile']}} @endif
                                </div>
                            </div>
                            <div style="margin-left:auto">
                                <span class="sdx-chip ok" id="acTotal">0 of {{$totalModules}} screens allowed</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="sdx-card">
                    <div class="sdx-cb">
                        <div class="ac-bar">
                            <div class="sdx-f grow">
                                <label for="acSearch">Find a screen</label>
                                <input type="text" class="sdx-in" id="acSearch"
                                       placeholder="Type a screen name — sections filter as you type"
                                       autocomplete="off">
                            </div>
                            <div class="btns">
                                <a href="javascript:;" class="sdx-btn ghost sm" id="acOpenAll">Expand all</a>
                                <a href="javascript:;" class="sdx-btn ghost sm" id="acShutAll">Collapse all</a>
                                <a href="javascript:;" class="sdx-btn ghost sm" id="acClearAll">Clear everything</a>
                            </div>
                        </div>
                    </div>
                </div>

                {{--
                   One section per sidebar group. A section opens by itself when
                   something in it is already allowed, so an admin arriving at an
                   existing employee sees what they have without hunting for it.
                --}}
                @foreach($groups as $group)
                    <?php
                        $allowed = 0;

                        foreach ($group['modules'] as $m) {
                            $r = $getRoleDetails->firstWhere('module_id', $m['id']);
                            if ($r && $r['view_access'] == 1) { $allowed++; }
                        }
                    ?>
                    <div class="ac-sec {{ $allowed > 0 ? 'open' : '' }}" data-sec>
                        <div class="ac-sh">
                            <span class="ix"><i class="{{$group['icon']}}"></i></span>
                            <span class="t">{{$group['name']}}</span>
                            <span class="sdx-chip {{ $allowed ? 'ok' : 'mute' }}" data-count>
                                {{$allowed}} of {{count($group['modules'])}}
                            </span>
                            <a href="javascript:;" class="sdx-btn ghost sm" data-sec-all>All</a>
                            <a href="javascript:;" class="sdx-btn ghost sm" data-sec-none>None</a>
                            <i class="fa fa-angle-right caret"></i>
                        </div>
                        <div class="ac-sb">
                            <table class="ac-table">
                                <thead>
                                    <tr>
                                        <th>Screen</th>
                                        <th class="c">View</th>
                                        <th class="c">Edit</th>
                                        <th class="c">Delete</th>
                                        <th>Extra Rights</th>
                                    </tr>
                                </thead>
                                <tbody>
                                @foreach($group['modules'] as $module)
                                    @php
                                        $roleDetail = $getRoleDetails->firstWhere('module_id', $module['id']);

                                        $viewChecked   = $roleDetail && $roleDetail['view_access'] == 1;
                                        $editChecked   = $roleDetail && $roleDetail['edit_access'] == 1;
                                        $deleteChecked = $roleDetail && $roleDetail['delete_access'] == 1;

                                        // Decode JSON extra_permissions or default empty array
                                        $extraPermissions = [];
                                        if ($roleDetail && !empty($roleDetail['extra_permissions'])) {
                                            $extraPermissions = json_decode($roleDetail['extra_permissions'], true) ?: [];
                                        }

                                        // Parse extra_fields from module (comma separated string)
                                        $extraFields = [];
                                        if (!empty($module['extra_fields'])) {
                                            $extraFields = explode(',', $module['extra_fields']);
                                        }

                                        $label = trim(preg_replace('/\s+/', ' ', $module['name']));
                                    @endphp

                                    <input type="hidden" name="module_id[{{ $module['id'] }}][id]" value="{{ $module['id'] }}">

                                    <tr data-row data-name="{{ strtolower($label) }}">
                                        <td><span class="ac-name">{{ $label }}</span></td>

                                        <td class="c">
                                            <label class="ac-box {{ $viewChecked ? 'on' : '' }}" data-lvl="view">
                                                <input type="checkbox" name="module_id[{{ $module['id'] }}][view_access]" value="1" {{ $viewChecked ? 'checked' : '' }}>
                                                <i class="fa fa-check"></i>
                                            </label>
                                        </td>

                                        <td class="c">
                                            @if(!empty($module['edit_route']))
                                                <label class="ac-box {{ $editChecked ? 'on' : '' }}" data-lvl="edit">
                                                    <input type="checkbox" name="module_id[{{ $module['id'] }}][edit_access]" value="1" {{ $editChecked ? 'checked' : '' }}>
                                                    <i class="fa fa-check"></i>
                                                </label>
                                            @else
                                                <span class="ac-dash" title="This screen has nothing to edit">—</span>
                                            @endif
                                        </td>

                                        <td class="c">
                                            @if(!empty($module['delete_route']))
                                                <label class="ac-box {{ $deleteChecked ? 'on' : '' }}" data-lvl="delete">
                                                    <input type="checkbox" name="module_id[{{ $module['id'] }}][delete_access]" value="1" {{ $deleteChecked ? 'checked' : '' }}>
                                                    <i class="fa fa-check"></i>
                                                </label>
                                            @else
                                                <span class="ac-dash" title="This screen has nothing to delete">—</span>
                                            @endif
                                        </td>

                                        <td>
                                            @if($extraFields)
                                                <div class="ac-extras">
                                                    @foreach($extraFields as $field)
                                                        @php
                                                            $field = trim($field);
                                                            $on = isset($extraPermissions[$field]) && $extraPermissions[$field] == 1;
                                                        @endphp
                                                        <label class="ac-extra {{ $on ? 'on' : '' }}">
                                                            <input type="checkbox"
                                                                   name="module_id[{{ $module['id'] }}][extra_permissions][{{ $field }}]"
                                                                   value="1" {{ $on ? 'checked' : '' }}>
                                                            {{ ucwords(str_replace('_', ' ', $field)) }}
                                                        </label>
                                                    @endforeach
                                                </div>
                                            @else
                                                <span class="ac-dash">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach

                <div class="ac-empty" id="acEmpty">No screen matches that search.</div>

                {{--
                   Status access. These four lists were missing from the form
                   while the controller still saved them, so every save wiped
                   whatever the employee had. They are rendered now, which is
                   what keeps them.
                --}}
                <?php
                    $materialStatusArr = materialStatus();
                    array_push($materialStatusArr, 'QC Approved', 'QC Rejected');

                    $ihpStatusArr = IHPstatus();
                    $ospStatusArr = OSPstatus();

                    $statusBlocks = [
                        ['Raw Material — may see', 'view_inventory_access', $materialStatusArr],
                        ['Raw Material — may move on', 'update_inventory_access', $materialStatusArr],
                        ['In-house Product — may see', 'view_ihp_access', $ihpStatusArr],
                        ['In-house Product — may move on', 'update_ihp_access', $ihpStatusArr],
                        ['Outsourced Product — may see', 'view_osp_access', $ospStatusArr],
                        ['Outsourced Product — may move on', 'update_osp_access', $ospStatusArr],
                    ];
                ?>
                <div class="sdx-card">
                    <div class="sdx-ch">
                        <div class="t"><span class="ix"><i class="fa fa-flask"></i></span>
                            Material Status Access
                            <small>which QC stages this employee may see, and which they may move material into</small>
                        </div>
                    </div>
                    <div class="sdx-cb">
                        <div class="ac-status">
                            @foreach($statusBlocks as $block)
                                <?php
                                    list($label, $field, $options) = $block;
                                    $selected = array_filter(explode(',', (string) $userinfo[$field]));
                                ?>
                                <div class="sdx-f">
                                    <label>{{ $label }}</label>
                                    <select class="form-control select2" name="{{ $field }}[]" multiple>
                                        @foreach($options as $status)
                                            <option value="{{ $status }}" @if(in_array($status, $selected)) selected @endif>{{ $status }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="sdx-actions">
                    <span class="note"><i class="fa fa-info-circle"></i> Nothing changes until this is saved.</span>
                    <button class="sdx-btn g" type="submit" id="acSave">Save Access</button>
                </div>

            </form>

        </div>
    </div>
</div>

<script type="text/javascript">
/* ══════════════ Employee Access ══════════════ */

/* A box and its hidden checkbox are kept in step by hand, because the box is
   what is painted and the checkbox is what posts. */
function acSet($box, on){
    $box.toggleClass('on', on).find('input').prop('checked', on);
}

/**
 * Edit and Delete are separate routes in the permission check, not levels on
 * top of View — an employee can hold Edit with no View and reach the edit
 * screen while the list it is reached from is barred. Nobody means that, so
 * the rows cascade: granting Edit or Delete grants View, and taking View away
 * takes the rest with it.
 */
function acCascade($row, lvl, on){
    if (on && lvl !== 'view') {
        acSet($row.find('.ac-box[data-lvl="view"]'), true);
    }

    if (!on && lvl === 'view') {
        $row.find('.ac-box[data-lvl="edit"], .ac-box[data-lvl="delete"]').each(function(){
            acSet($(this), false);
        });
    }
}

/** Section counts and the headline, recomputed from what is on screen. */
function acRecount(){
    var total = 0;

    $('#acPage [data-sec]').each(function(){
        var $sec = $(this);
        var on   = $sec.find('.ac-box[data-lvl="view"].on').length;
        var all  = $sec.find('.ac-box[data-lvl="view"]').length;

        $sec.find('[data-count]').text(on + ' of ' + all)
            .toggleClass('ok', on > 0).toggleClass('mute', on === 0);

        total += on;
    });

    $('#acTotal').text(total + ' of ' + $('#acPage .ac-box[data-lvl="view"]').length + ' screens allowed')
        .toggleClass('ok', total > 0).toggleClass('mute', total === 0);
}

$(document).on('click', '#acPage .ac-box', function(e){
    e.preventDefault();

    var $box = $(this);
    var on   = !$box.hasClass('on');

    acSet($box, on);
    acCascade($box.closest('[data-row]'), $box.data('lvl'), on);
    acRecount();
});

$(document).on('click', '#acPage .ac-extra', function(e){
    e.preventDefault();

    var $pill = $(this);
    var on    = !$pill.hasClass('on');

    $pill.toggleClass('on', on).find('input').prop('checked', on);
});

/* Opening a section is a click anywhere on its header except its buttons. */
$(document).on('click', '#acPage .ac-sh', function(e){
    if ($(e.target).closest('[data-sec-all], [data-sec-none]').length) { return; }

    $(this).closest('[data-sec]').toggleClass('open');
});

$(document).on('click', '#acPage [data-sec-all]', function(){
    $(this).closest('[data-sec]').addClass('open').find('.ac-box').each(function(){
        acSet($(this), true);
    });
    acRecount();
});

$(document).on('click', '#acPage [data-sec-none]', function(){
    $(this).closest('[data-sec]').find('.ac-box').each(function(){
        acSet($(this), false);
    });
    acRecount();
});

$(document).on('click', '#acOpenAll', function(){ $('#acPage [data-sec]').addClass('open'); });
$(document).on('click', '#acShutAll', function(){ $('#acPage [data-sec]').removeClass('open'); });

$(document).on('click', '#acClearAll', function(){
    $('#acPage .ac-box').each(function(){ acSet($(this), false); });
    $('#acPage .ac-extra').removeClass('on').find('input').prop('checked', false);
    acRecount();
});

/* Search across every section at once: rows that do not match are hidden,
   sections with no match left go with them, and matching sections open so the
   hit is visible without another click. */
$(document).on('input', '#acSearch', function(){
    var q = $.trim($(this).val()).toLowerCase();
    var any = false;

    $('#acPage [data-sec]').each(function(){
        var $sec  = $(this);
        var shown = 0;

        $sec.find('[data-row]').each(function(){
            var hit = !q || $(this).data('name').indexOf(q) !== -1;
            $(this).toggle(hit);
            if (hit) { shown++; }
        });

        $sec.toggle(shown > 0);
        if (shown > 0) { any = true; }

        if (q) { $sec.toggleClass('open', shown > 0); }
    });

    $('#acEmpty').toggle(!any);
});

/* Saving moves access, so it goes exactly once however many times the button
   is pressed. */
var AC_SAVING = false;

$(document).on('submit', '#subadminForm', function(){
    if (AC_SAVING) { return false; }

    AC_SAVING = true;
    $('#acSave').prop('disabled', true).text('Saving…');

    return true;
});

$(function(){ acRecount(); });
</script>
@endsection
