<?php
/** Starter templates (extras.php offers them under Templates; nothing is used unless someone picks it). category => [ [ name, subject, paragraphs ], … ]. [words] are blanks to fill in. */
if ( ! defined( 'ABSPATH' ) ) exit;
return array(
	'donations' => array(
		array( 'Asking for support', 'A partner in our work', array( '{greeting},', 'I hope you and the {family_name|family} are well.', 'Our work this year has reached many people, and it happens because of friends who care. I am writing to ask whether you would be a partner in [program].', 'A gift of any size helps. If you would like to hear more first, reply here and we can find a time to talk.', 'With gratitude and warm wishes,' ) ),
		array( 'Renewing a gift', 'Your partnership', array( '{greeting},', 'Your {donation_amount|generous} gift made a real difference, and I have wanted to tell you so.', 'As we plan the coming year, I hope you will consider renewing your support. It goes directly to [program].', 'Thank you for being part of this. I am always glad to answer questions.', 'Warm regards,' ) ),
	),
	'thanks' => array(
		array( 'Thank you for your donation', 'Thank you', array( '{greeting},', 'Thank you for your kind donation. It came at a good time and is already being put to use.', 'May the mitzvah of tzedakah bring you and your family blessing, health and good news.', 'With appreciation,' ) ),
		array( 'Thank you for your help', 'Thank you for your help', array( '{greeting},', 'Thank you for helping with [event name]. People noticed how warm and well run it was, and much of that was you.', 'It is a pleasure to work with you.', 'Warmly,' ) ),
	),
	'shabbat' => array(
		array( 'Shabbat dinner at our home', 'Join us for Shabbat dinner', array( '{greeting},', 'We would love to have you at our Shabbat table on Friday, [date], at [time].', 'There will be homemade food, good company and plenty of time to talk. No background is needed; just come as you are.', 'Please let us know if you can join us, how many you will be, and whether there is anything you do not eat.', 'Looking forward,' ) ),
		array( 'Community Shabbat dinner', 'Community Shabbat dinner, [date]', array( '{greeting},', 'You are invited to our community Shabbat dinner on Friday, [date], at [time], at [place].', 'Please reply by [reply date] so we can set a place for you. Friends and family are welcome.', 'Hope to see you,' ) ),
	),
	'yomtov' => array(
		array( 'Before the holiday', 'Warm wishes for [holiday]', array( '{greeting},', '[holiday] is almost here, and we were thinking of you.', 'If you need a place for a meal, anything for the holiday, or just want to know the times, please write to us. We are happy to help.', 'Wishing you and your family a happy and meaningful Yom Tov,' ) ),
		array( 'New year greeting', 'Shanah tovah', array( '{greeting},', 'As the new year begins, we wish you and your loved ones a good and sweet year, with health, happiness and nachas.', 'May you be inscribed and sealed for good,' ) ),
	),
	'birthday' => array(
		array( 'Happy birthday', 'Happy birthday', array( '{greeting},', 'Wishing you a very happy birthday.', 'A birthday is a day to be glad for all you have done and to choose one good thing for the year ahead. May it be a year of health, joy and success in everything you do.', 'Warmly,' ) ),
		array( 'Hebrew birthday', 'Your Hebrew birthday', array( '{greeting},', 'Your Hebrew birthday is on [date]. Mazal tov.', 'It is a good custom to give a little tzedakah, learn some Torah and thank G‑d for the year that was. If you would like to do something together, I would be glad to join you.', 'May it be a year of blessing,' ) ),
	),
	'yahrzeit' => array(
		array( 'Yahrzeit reminder', 'The yahrzeit of [name of the person]', array( '{greeting},', 'I am writing to remind you that the yahrzeit of [their relative] is on [date], beginning the evening before.', 'It is customary to light a candle that evening, say Kaddish and give tzedakah in their memory. If you would like help with a minyan or with Kaddish, please tell me and we will arrange it.', 'May the neshamah have an aliyah, and may you have only happy occasions,' ) ),
	),
	'events' => array(
		array( 'Event invitation', 'You are invited: [event name]', array( '{greeting},', 'We would be glad to have you at [event name].', '<b>When:</b> [date], [time]<br><b>Where:</b> [place]', '[details]', 'Please let us know if you can come. You are welcome to bring a friend.', 'See you there,' ) ),
		array( 'Reminder', 'Reminder: [event name] is on [date]', array( '{greeting},', 'A short reminder that [event name] is on [date] at [time], at [place].', 'If you have not replied yet, there is still room. If your plans changed, no problem; just let us know.', 'Looking forward to seeing you,' ) ),
	),
	'volunteers' => array(
		array( 'Asking for a hand', 'Could you lend a hand?', array( '{greeting},', 'We are getting ready for [event name] on [date] and could use some help with [task].', 'It would take about [time]. If you can come, even for part of it, reply and I will send the details.', 'Thank you for thinking about it,' ) ),
	),
	'welcome' => array(
		array( 'Welcome to the community', 'Welcome', array( '{greeting},', 'Welcome. We heard that you are new here and wanted to say hello.', 'Whether you are looking for a Shabbat meal, a class, kosher food or just a familiar face, please be in touch. There is no membership and nothing to sign up for.', 'Would you like to come for coffee or for Shabbat dinner? Tell us what suits you.', 'Warm regards,' ) ),
		array( 'Good to meet you', 'It was good to meet you', array( '{greeting},', 'It was a pleasure to meet you at [event name].', 'I would be glad to stay in touch. If there is anything you need or a topic you would like to learn about, my door is open.', 'All the best,' ) ),
	),
	'general' => array(
		array( 'Checking in', 'Thinking of you', array( '{greeting},', 'It has been a while since we spoke, and I wanted to see how you are.', 'If you have a few minutes this week, I would love to catch up.', 'Warmly,' ) ),
		array( 'Following up', 'Following up', array( '{greeting},', 'I am following up on our conversation about [topic].', 'Please let me know if you have any questions, or when would be a good time to talk.', 'Thank you,' ) ),
	),
);
