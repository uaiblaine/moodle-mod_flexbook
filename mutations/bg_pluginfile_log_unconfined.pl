# BG_pluginfile_log_unconfined: pluginfile asks for a log file without confining the log to the activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    if ($kind === 'log' && !flexbook_can_access_log_file($itemid, $context, $cm->id)) {~;
    $to = q~    if ($kind === 'log' && !flexbook_can_access_log_file($itemid, $context, 0)) {~;
}
s/\Q$from\E/$to/;
