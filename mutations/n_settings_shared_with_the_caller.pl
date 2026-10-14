# N_settings_shared_with_the_caller: The caller is handed the cached settings object itself.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return $settings ? (object) (array) $settings : false;~;
    $to = q~        return $settings ?: false;~;
}
s/\Q$from\E/$to/;
