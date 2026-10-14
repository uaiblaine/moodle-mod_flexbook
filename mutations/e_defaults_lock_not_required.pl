# E_defaults_lock_not_required: A defaults save proceeds when its lock is refused.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if (!$lock) {
                throw new \\moodle_exception('savelocktimeout', 'mod_flexbook');
            }
            try {
                $existingrecord~;
    $to = q~            try {
                $existingrecord~;
}
s/\Q$from\E/$to/;
