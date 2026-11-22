# RSJ_cap_setting_unbounded: A forced setting outside its bounds reaches the run.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~return min(self::MAX_WINDOWS_SETTING, max(self::MIN_WINDOWS_SETTING, (int) $value));~;
    $to = q~return (int) $value;~;
}
s/\Q$from\E/$to/;
