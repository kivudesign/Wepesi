<?php
/*
 * Directory protection: copied into application folders by autoIndexFolder()
 * when APP_ENV=prod, so a folder listing is never served.
 */
http_response_code(403);
exit('Forbidden');
