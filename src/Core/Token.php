<?php

namespace Wepesi\Core;

/**
 *
 */
class Token
{
    /**
     * @return mixed
     */
    public static function generate()
    {
        return Session::put(Config::get("session/token_name"), bin2hex(random_bytes(32)));
    }

    /**
     * @param $token
     * @return bool
     */
    public static function check($token): bool
    {
        $tokenName = Config::get("session/token_name");
        $stored = Session::get($tokenName);
        if (is_string($token) && is_string($stored) && hash_equals($stored, $token)) {
            Session::delete($tokenName);
            return true;
        }
        return false;
    }
}
