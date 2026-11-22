# RSA_checkpoint_to_config: The checkpoint writes the cursor to plugin config again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                $store->set(reconciler_state::CURSOR, json_encode($period + $cursor));
            },~;
    $to = q~                set_config('reconcile_cursor', json_encode($period + $cursor), 'mod_flexbook');
            },~;
}
s/\Q$from\E/$to/;
