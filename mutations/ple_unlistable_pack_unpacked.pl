# PLE_unlistable_pack_unpacked: A pack whose directory cannot be read counts as holding nothing.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!is_array($entries)) {
            // Nothing is known about what unpacking would write, so nothing is unpacked.
            throw new \moodle_exception('invalidpack', 'mod_flexbook');
        }
~;
    $to = q~        $entries = is_array($entries) ? $entries : [];
~;
}
s/\Q$from\E/$to/;
