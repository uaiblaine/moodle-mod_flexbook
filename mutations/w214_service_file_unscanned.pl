# W214_service_file_unscanned: a file sent to the service is stored unscanned.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~\core\antivirus\manager::scan_data($decodedcontent);~;
    $to = q~clearstatcache();~;
}
s/\Q$from\E/$to/;
