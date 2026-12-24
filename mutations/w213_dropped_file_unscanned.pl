# W213_dropped_file_unscanned: a dropped file is stored unscanned.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~\core\antivirus\manager::scan_file($pathname, $filename, true);~;
    $to = q~clearstatcache();~;
}
s/\Q$from\E/$to/;
