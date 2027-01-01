# ST21_log_file_capability_only: A learner's log file is read on :viewreport alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::is_staff($context, 'mod/flexbook:viewreport')
        && \mod_flexbook\util::learner_in_visible_group~;
    $to = q~        has_capability('mod/flexbook:viewreport', $context)
        && \mod_flexbook\util::learner_in_visible_group~;
}
s/\Q$from\E/$to/;
