<?php
declare(strict_types=1);
use Cake\Core\Configure;
$url = Configure::read('AppConfig.serverName') . '/users/neuesPasswortBestaetigen/' . $token;
?>
<?php echo $this->element('email/tableHead'); ?>
    <tbody>
        <?php echo $this->element('email/greeting', ['data' => $user]); ?>
        <tr>
            <td>
                <p>
                    du hast um ein neues Passwort angefragt. Bitte bestätige die Anfrage über diesen Link (1 Stunde gültig):<br />
                    <a href="<?php echo $url; ?>"><?php echo $url; ?></a>
                </p>
                <p>
                    Danach bekommst du dein neues Passwort per E-Mail. Falls du kein neues Passwort angefordert hast, kannst du diese E-Mail ignorieren.
                </p>
            </td>
        </tr>
    </tbody>
<?php echo $this->element('email/tableFoot'); ?>
