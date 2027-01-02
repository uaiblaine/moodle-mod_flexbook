# ST26_view_editor_flag_capability_only: The activity page marks an editor on :edit alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$isstaffeditor = \mod_flexbook\local\coursestaff::is_staff($modulecontext, 'mod/flexbook:edit');~;
    $to = q~$isstaffeditor = has_capability('mod/flexbook:edit', $modulecontext);~;
}
s/\Q$from\E/$to/;
