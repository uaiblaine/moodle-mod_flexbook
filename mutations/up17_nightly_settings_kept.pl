# UP17_nightly_settings_kept: the upgrade leaves the settings of the nightly search.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            unset_config($name, 'mod_flexbook');
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
