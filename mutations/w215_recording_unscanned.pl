# W215_recording_unscanned: a recording is stored unscanned.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~\core\antivirus\manager::scan_data($recording);~;
    $to = q~clearstatcache();~;
}
s/\Q$from\E/$to/;
