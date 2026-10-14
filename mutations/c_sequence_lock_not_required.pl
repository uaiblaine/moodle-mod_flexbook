# C_sequence_lock_not_required: A sequence write proceeds when its lock is refused.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $lock = $lockfactory->get_lock("sequence_{$instanceid}", self::EDIT_LOCK_WAIT);
        if (!$lock) {
            throw new \\moodle_exception('savelocktimeout', 'mod_flexbook');
        }~;
    $to = q~        $lock = $lockfactory->get_lock("sequence_{$instanceid}", self::EDIT_LOCK_WAIT);~;
}
s/\Q$from\E/$to/;
