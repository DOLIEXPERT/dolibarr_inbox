<?php
/* Copyright (C) 2026 THERSANE www.thersane.fr
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    test/phpunit/InboxSpoofedBounceTest.php
 * \ingroup inbox
 * \brief   Reports of a mail written in our name (1.165.0): origin of the mail refused, DKIM checked by inbox
 */

// From the command line only, never from the web: test/ stays in the Git branches
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

require_once __DIR__.'/InboxTestCase.php';
dol_include_once('/inbox/class/inboxbounce.class.php');
dol_include_once('/inbox/class/inboxdkimverify.class.php');
dol_include_once('/inbox/class/inboxtrusteddomain.class.php');

/**
 * Tests of InboxBounce::origin() and InboxDkimVerify
 */
class InboxSpoofedBounceTest extends InboxTestCase
{
	/** Domain of the test mailboxes: « ours » */
	const OWN = 'inbox-test.invalid';

	/** @var string|null Private key of the DKIM tests */
	protected static $pem = null;

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		InboxDkimVerify::setResolver(function ($name) {
			return null;
		});
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		InboxDkimVerify::setResolver(null);
		unset($conf->global->INBOX_KNOWN_DKIM_SELECTORS);
		parent::tearDown();
	}

	/**
	 * The copy of the real case (anonymized): a phishing for passwords written in the name of our admin
	 *
	 * @param string $head Extra header lines (a DKIM-Signature...)
	 * @return string
	 */
	protected function copy($head = '')
	{
		return $head."Received: from [192.0.2.201] (port=50173)\r\n\tby host.relay.example.invalid with esmtpsa (TLS1.3)\r\n\t(envelope-from <admin@".self::OWN.">)\r\n\tid 1xXvdL-0000000EQ1k-0m4c\r\n\tfor contact@".self::OWN.";\r\n\tMon, 30 Nov 2026 07:17:06 +0000\r\n"
			."From: Server Administrator <admin@".self::OWN.">\r\nTo: contact@".self::OWN."\r\nDate: 29 Nov 2026 23:17:06 -0800\r\nMessage-ID: <20261129231706.CE94C9F0553657A1@".self::OWN.">\r\n"
			."MIME-Version: 1.0\r\nContent-Type: text/html\r\n\r\n"
			."<p>The password to your email contact@".self::OWN." is scheduled to expire soon.</p><a href=\"https://piege.invalid/?email=contact@".self::OWN."\">Keep Same Password</a>\r\n";
	}

	/**
	 * A report as Exim writes it (the real case, anonymized)
	 *
	 * @param array<string,string> $o copy, copy_type, reporter, recipient, status, diagnostic, note
	 * @return string
	 */
	protected function report(array $o = array())
	{
		$o += array(
			'copy' => $this->copy(), 'copy_type' => 'message/rfc822', 'reporter' => 'host.relay.example.invalid', 'recipient' => 'contact@'.self::OWN,
			'status' => '5.0.0', 'diagnostic' => 'smtp; 550 5.7.23 SPF validation failed.  : Reason: default', 'note' => '',
		);

		return "From: Mail Delivery System <Mailer-Daemon@".$o['reporter'].">\r\nTo: admin@".self::OWN."\r\nSubject: Mail delivery failed: returning message to sender\r\n"
			."Message-Id: <E1xXvdL-0000000EQDX-3Dnk@".$o['reporter'].">\r\nDate: Mon, 30 Nov 2026 07:17:07 +0000\r\nX-Failed-Recipients: ".$o['recipient']."\r\nAuto-Submitted: auto-replied\r\n"
			."MIME-Version: 1.0\r\nContent-Type: multipart/report; report-type=delivery-status; boundary=1796023027-eximdsn-121211842\r\n\r\n"
			."--1796023027-eximdsn-121211842\r\nContent-type: text/plain; charset=us-ascii\r\n\r\nThis message was created automatically by mail delivery software.\r\n".$o['note']."\r\n"
			."--1796023027-eximdsn-121211842\r\nContent-type: message/delivery-status\r\n\r\nReporting-MTA: dns; ".$o['reporter']."\r\n\r\n"
			."Action: failed\r\nFinal-Recipient: rfc822;".$o['recipient']."\r\nStatus: ".$o['status']."\r\nRemote-MTA: dns; mail.".self::OWN."\r\nDiagnostic-Code: ".$o['diagnostic']."\r\n\r\n"
			."--1796023027-eximdsn-121211842\r\nContent-type: ".$o['copy_type']."\r\n\r\n".$o['copy']."\r\n--1796023027-eximdsn-121211842--\r\n";
	}

	/**
	 * @param string $raw Report
	 * @return array<string,mixed>
	 */
	protected function origin($raw)
	{
		$r = InboxBounce::parse($raw);
		$this->assertNotNull($r);

		return (new InboxBounce($this->db))->origin($raw, $r);
	}

	/**
	 * @param array<string,mixed> $origin Origin
	 * @return string[]
	 */
	protected static function codes(array $origin)
	{
		return array_column($origin['signals'], 'code');
	}

	/**
	 * The real case: refused by our own server for SPF, copy unsigned, submitted elsewhere
	 *
	 * @return void
	 */
	public function testSpoofedReport()
	{
		$this->box(true);
		$o = $this->origin($this->report());
		$this->assertSame('spoofed', $o['verdict']);
		$this->assertSame('admin@'.self::OWN, $o['claimed']);
		$this->assertSame('20261129231706.CE94C9F0553657A1@'.self::OWN, $o['original']);
		$this->assertSame(array('no_trace', 'auth_refused', 'own_server_refused', 'no_own_dkim', 'foreign_origin'), self::codes($o));
		$values = array_column($o['signals'], 'value', 'code');
		$this->assertStringContainsString('5.7.23 SPF validation failed', $values['auth_refused']);
		$this->assertSame('contact@'.self::OWN, $values['own_server_refused']);
		$this->assertSame('host.relay.example.invalid', $values['foreign_origin']);

		// Its head only (Postfix text/rfc822-headers): the missing signature still shows
		$headOnly = $this->report(array('copy' => substr($this->copy(), 0, strpos($this->copy(), "\r\n\r\n") + 2), 'copy_type' => 'text/rfc822-headers'));
		$o = $this->origin($headOnly);
		$this->assertSame('spoofed', $o['verdict']);
		$this->assertContains('no_own_dkim', self::codes($o));

		// No copy at all: the claimed sender is the address the report came to; the refusal for SPF is enough
		$o = $this->origin($this->report(array('copy' => '', 'copy_type' => 'text/plain')));
		$this->assertSame('admin@'.self::OWN, $o['claimed']);
		$this->assertSame('spoofed', $o['verdict']);
		$this->assertNotContains('no_own_dkim', self::codes($o), 'no copy: nothing said about its signature');
	}

	/**
	 * A mail really sent from here stays shown as before, whatever its report says
	 *
	 * @return void
	 */
	public function testSentHereStaysUnknown()
	{
		$a = $this->box(true);
		$p = $this->db->prefix();
		$this->assertNotFalse($this->db->query("INSERT INTO ".$p."inbox_outbox (entity, fk_user, fk_account, message_id, subject, date_send, status, date_creation) VALUES (1, ".((int) $this->admin->id).", ".((int) $a->id).","
			." '20261129231706.CE94C9F0553657A1@".self::OWN."', 'Devis', '".$this->db->idate(dol_now())."', 1, '".$this->db->idate(dol_now())."')"), (string) $this->db->lasterror());
		$o = $this->origin($this->report());
		$this->assertSame('unknown', $o['verdict']);
		$this->assertSame(array('trace'), self::codes($o));
		$this->db->query("DELETE FROM ".$p."inbox_outbox WHERE message_id = '20261129231706.CE94C9F0553657A1@".self::OWN."'");
	}

	/**
	 * Cases that must stay « unknown »: a sender not ours, our own server telling a mail of ours did not leave, a
	 * mailbox on an open service, a delay
	 *
	 * @return void
	 */
	public function testNotSpoofed()
	{
		$this->box(true);
		$other = str_replace('admin@'.self::OWN, 'someone@elsewhere.invalid', $this->report());
		$o = $this->origin($other);
		$this->assertSame('unknown', $o['verdict']);
		$this->assertSame(array(), $o['signals'], 'a sender not ours: not our business');

		// Our own server says a colleague does not exist: a mail of ours that did not leave, never a spoofing
		$local = $this->report(array('reporter' => 'mx.'.self::OWN, 'status' => '5.1.1', 'diagnostic' => 'smtp; 550 5.1.1 User unknown',
			'copy' => str_replace('host.relay.example.invalid', 'mx.'.self::OWN, $this->copy())));
		$o = $this->origin($local);
		$this->assertSame('unknown', $o['verdict']);
		$this->assertContains('no_own_dkim', self::codes($o), 'said, but not strong when our server reports');
		$this->assertNotContains('own_server_refused', self::codes($o));
		$this->assertNotContains('foreign_origin', self::codes($o));

		// Only a delay: no failure, nothing to say
		$delayed = str_replace("Action: failed", "Action: delayed", $this->report());
		$this->assertSame('unknown', $this->origin($delayed)['verdict']);
	}

	/**
	 * A mailbox on an open service does not make that domain ours
	 *
	 * @return void
	 */
	public function testOpenServiceIsNotOurs()
	{
		$a = $this->box(true, array('email' => 'devis.inbox.test@gmail.com'));
		try {
			$raw = str_replace(self::OWN, 'gmail.com', $this->report());
			$o = $this->origin($raw);
			$this->assertSame('unknown', $o['verdict']);
			$this->assertSame(array(), $o['signals']);
		} finally {
			// Not an address of the test domain: the common cleanup would leave it
			$this->db->query("DELETE FROM ".$this->db->prefix()."inbox_account_access WHERE fk_account = ".((int) $a->id));
			$this->db->query("DELETE FROM ".$this->db->prefix()."inbox_folder WHERE fk_account = ".((int) $a->id));
			$this->db->query("DELETE FROM ".$this->db->prefix()."inbox_account WHERE rowid = ".((int) $a->id));
		}
	}

	/**
	 * @return void
	 */
	public function testAuthRefusal()
	{
		$this->assertTrue(InboxBounce::authRefusal('5.7.26', ''));
		$this->assertTrue(InboxBounce::authRefusal('5.0.0', '550 5.7.23 SPF validation failed'));
		$this->assertTrue(InboxBounce::authRefusal('5.7.1', '550 5.7.1 Unauthenticated email is not accepted due to the sending domain DMARC policy'));
		$this->assertFalse(InboxBounce::authRefusal('5.1.1', '550 5.1.1 User unknown'));
		$this->assertFalse(InboxBounce::authRefusal('5.7.1', '554 5.7.1 Relay access denied'));
	}

	/**
	 * A copy signed by another implementation (SwiftMailer, shipped with Dolibarr), checked by inbox
	 *
	 * @param string $canon relaxed or simple
	 * @param string $body  Body
	 * @return string Raw signed mail
	 */
	protected function signed($canon = 'relaxed', $body = "<p>Devis  joint </p>\n\n\n")
	{
		$swift = DOL_DOCUMENT_ROOT.'/includes/swiftmailer/lib/swift_required.php';
		if (!is_readable($swift)) {
			$this->markTestSkipped('SwiftMailer not shipped with this Dolibarr');
		}
		require_once DOL_DOCUMENT_ROOT.'/includes/swiftmailer/lexer/lib/Doctrine/Common/Lexer/AbstractLexer.php';
		require_once DOL_DOCUMENT_ROOT.'/includes/swiftmailer/autoload.php';
		require_once $swift;
		if (self::$pem === null) {
			$key = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
			openssl_pkey_export($key, $pem);
			self::$pem = $pem;
		}
		$pub = openssl_pkey_get_details(openssl_pkey_get_private(self::$pem))['key'];
		$p = preg_replace('/-----[^-]+-----|\s+/', '', $pub);
		InboxDkimVerify::setResolver(function ($name) use ($p) {
			return $name === 'mail._domainkey.'.self::OWN ? 'v=DKIM1; k=rsa; p='.$p : null;
		});
		$m = new Swift_Message('Devis  118');
		$m->setFrom('admin@'.self::OWN)->setTo('client@elsewhere.invalid')->setBody($body, 'text/html');
		$signer = new Swift_Signers_DKIMSigner(self::$pem, self::OWN, 'mail');
		$signer->setHeaderCanon($canon);
		$signer->setBodyCanon($canon);
		$m->attachSigner($signer);

		return $m->toString();
	}

	/**
	 * @return void
	 */
	public function testDkimVerify()
	{
		foreach (array('relaxed', 'simple') as $canon) {
			$raw = $this->signed($canon);
			$r = InboxDkimVerify::verify($raw, array(self::OWN));
			$this->assertSame('pass', $r[0]['result'], $canon);
			$this->assertSame('mail', $r[0]['s']);
			$this->assertSame(array(), InboxDkimVerify::verify($raw, array('elsewhere.invalid')), 'only the domains given are checked');
			$this->assertSame('fail', InboxDkimVerify::verify(str_replace('Devis  joint', 'Devis faux', $raw), array(self::OWN))[0]['result'], $canon.': body changed');
			$this->assertSame('signature', InboxDkimVerify::verify(preg_replace('/^Subject: .*$/m', 'Subject: Facture', $raw), array(self::OWN))[0]['reason'], $canon.': head changed');
			$this->assertSame('unverifiable', InboxDkimVerify::verify(str_replace('Devis  joint', 'Devis faux', $raw), array(self::OWN), true)[0]['result'], $canon.': copy cut');
		}
		// No key in the DNS, a tag l=, an old algorithm: nothing can be said
		$raw = $this->signed();
		$this->assertSame('key', InboxDkimVerify::verify(str_replace('s=mail;', 's=other;', $raw), array(self::OWN))[0]['reason']);
		$this->assertSame('length', InboxDkimVerify::verify(str_replace('s=mail;', 's=mail; l=10;', $raw), array(self::OWN))[0]['reason']);
		$this->assertSame('algorithm', InboxDkimVerify::verify(str_replace('a=rsa-sha256', 'a=rsa-sha1', $raw), array(self::OWN))[0]['reason']);
		// A revoked key (p= empty)
		InboxDkimVerify::setResolver(function ($name) {
			return 'v=DKIM1; p=';
		});
		$this->assertSame('unverifiable', InboxDkimVerify::verify($raw, array(self::OWN))[0]['result']);
		// A signature written by hand: false
		$fake = "DKIM-Signature: v=1; a=rsa-sha256; c=relaxed/relaxed; d=".self::OWN."; s=mail; h=from:to:subject; bh=AAAA; b=AAAA\r\n".$this->copy();
		$this->assertSame('fail', InboxDkimVerify::verify($fake, array(self::OWN))[0]['result']);
	}

	/**
	 * Origin with a copy signed by our domain: left from here without a trace, unless the tool is declared; a false
	 * signature of ours is a strong clue
	 *
	 * @return void
	 */
	public function testOriginWithSignature()
	{
		global $conf;

		$this->box(true);
		$signed = $this->signed();
		$o = $this->origin($this->report(array('copy' => $signed)));
		$this->assertSame('ours_untracked', $o['verdict']);
		$this->assertSame(self::OWN.':mail', $o['selector']);

		$conf->global->INBOX_KNOWN_DKIM_SELECTORS = 'other.invalid:x, '.self::OWN.':mail';
		$this->assertSame('unknown', $this->origin($this->report(array('copy' => $signed)))['verdict'], 'a sending tool of ours');
		unset($conf->global->INBOX_KNOWN_DKIM_SELECTORS);

		$o = $this->origin($this->report(array('copy' => str_replace('Devis  joint', 'Devis faux', $signed))));
		$this->assertSame('spoofed', $o['verdict']);
		$this->assertContains('bad_own_dkim', self::codes($o));

		// A copy cut by the server that returned it: neither a proof nor a clue
		$o = $this->origin($this->report(array('copy' => str_replace('Devis  joint', 'Devis faux', $signed), 'note' => '------ This is a copy of the message, including all the headers. ------ message truncated')));
		$this->assertNotContains('bad_own_dkim', self::codes($o));
		$this->assertNotContains('no_own_dkim', self::codes($o));
		$this->assertSame('spoofed', $o['verdict'], 'still told by the refusal for SPF');
	}
}
