# AF_log_not_confined: A log file is served through any activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    if ($cmid && (int) $log->cmid !== (int) $cmid) {~;
    $to = q~    if (false) {~;
}
s/\Q$from\E/$to/;
