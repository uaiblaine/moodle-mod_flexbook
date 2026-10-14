# L_erasure_list_unrouted: The privacy erasure decides whose data to delete from the replica.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $userids = \\mod_flexbook\\util::read_from_primary(
            function () use ($DB, $sql, $context) {
                return $DB->get_fieldset_sql($sql, ['cmid' => $context->instanceid, 'logcmid' => $context->instanceid]);
            },
            'flexbook_completion',
            'flexbook_log'
        );~;
    $to = q~        $userids = $DB->get_fieldset_sql($sql, ['cmid' => $context->instanceid, 'logcmid' => $context->instanceid]);~;
}
s/\Q$from\E/$to/;
