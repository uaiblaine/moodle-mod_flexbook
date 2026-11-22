# RTC_clear_time_ignored: Any live detail with a completion time beats the clear, an older one included.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~return is_numeric($completed) && (float) $completed > $time;~;
    $to = q~return is_numeric($completed);~;
}
s/\Q$from\E/$to/;
