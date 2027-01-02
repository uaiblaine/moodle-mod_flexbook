# GRE_log_file_ignores_groups: A learner's file is served to a report reader of another group.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        && \mod_flexbook\util::learner_in_visible_group($context, (int) $log->userid)
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
