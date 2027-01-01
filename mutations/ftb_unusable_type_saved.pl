# FTB_unusable_type_saved: A form saves an interaction of a type the site may not use.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\util::require_usable_type($data->type);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
