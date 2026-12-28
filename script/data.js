(() => {
  const ticketOptions = (standardPrice) => [
    { id: 'vip', name: 'VIP Ticket', description: 'Premium seating with priority entry (1 pax)', price: standardPrice * 3, originalPrice: standardPrice * 3.5, badge: 'On sale', maxQuantity: 6 },
    { id: 'couple', name: 'Couple Ticket (2 pax)', description: 'Admit two guests together', price: standardPrice * 1.8, originalPrice: standardPrice * 2, badge: 'On sale', maxQuantity: 4 },
    { id: 'group', name: 'Group Ticket (4 pax)', description: 'A better rate when you come as a group', price: standardPrice * 3.2, originalPrice: standardPrice * 4, badge: 'On sale', maxQuantity: 5 },
    { id: 'student', name: 'Student Discount', description: 'Valid student ID required at entry', price: Math.round(standardPrice * 0.65), originalPrice: standardPrice, badge: 'Student offer', maxQuantity: 8 },
    { id: 'early-bird', name: 'Early Bird', description: 'Limited advance purchase ticket', price: Math.round(standardPrice * 0.8), originalPrice: standardPrice, badge: 'Early bird', maxQuantity: 10 }
  ];

  window.EVENT_DATA = [
    {
      id: 'last-letter', title: 'The Last Letter', category: 'Theatre', subtitle: 'A story of everything we left unsaid', organizer: 'Hark Angel Films',
      description: 'An intimate live drama about home, memory and the words we leave unsaid.', date: 'Sunday, February 14, 2027 · 06:00 PM', endDate: 'Ends Sunday, February 14 · 09:00 PM', venue: 'Kenya National Theatre', address: 'Harry Thuku Road, Nairobi, Kenya', mapQuery: 'Kenya National Theatre Nairobi', posterClass: 'poster-letter', posterKicker: 'HARK ANGEL FILMS PRESENTS', posterTitle: 'THE\nLAST\nLETTER', posterSubtitle: 'A story of everything\nwe left unsaid', posterFooter: 'ONE NIGHT CAN CHANGE EVERYTHING', tickets: ticketOptions(1500)
    },
    {
      id: 'laughing-matters', title: 'Laughing Matters', category: 'Comedy', subtitle: 'Big jokes. Small room. Zero chill.', organizer: 'Hark Angel Films',
      description: 'A live comedy night with Nairobi performers, sharp stories and a room full of laughs.', date: 'Saturday, February 20, 2027 · 08:00 PM', endDate: 'Ends Saturday, February 20 · 10:00 PM', venue: 'The Alchemist', address: 'Westlands Road, Nairobi, Kenya', mapQuery: 'The Alchemist Nairobi', posterClass: 'poster-laugh', posterKicker: 'A HARK ANGEL FILMS COMEDY NIGHT', posterTitle: 'LAUGHING\nMATTERS', posterSubtitle: 'Big jokes. Small room.\nZero chill.', posterFooter: 'LIVE IN NAIROBI · 8PM', tickets: ticketOptions(1200)
    },
    {
      id: 'ngong-road', title: 'The House on Ngong Road', category: 'Theatre', subtitle: 'Every home keeps one secret.', organizer: 'Hark Angel Films',
      description: 'An original Hark Angel Films play about the family stories hidden behind familiar doors.', date: 'Friday, March 5, 2027 · 06:30 PM', endDate: 'Ends Friday, March 5 · 09:00 PM', venue: 'Kenya National Theatre', address: 'Harry Thuku Road, Nairobi, Kenya', mapQuery: 'Kenya National Theatre Nairobi', posterClass: 'poster-house', posterKicker: 'AN ORIGINAL HARK ANGEL FILMS PLAY', posterTitle: 'THE HOUSE\nON\nNGONG ROAD', posterSubtitle: 'Every home keeps\none secret.', posterFooter: 'COMING TO THE STAGE', tickets: ticketOptions(1800)
    },
    {
      id: 'find-your-voice', title: 'Find Your Voice', category: 'Workshop', subtitle: 'A theatre lab for curious people', organizer: 'Hark Angel Films',
      description: 'A welcoming, hands-on theatre workshop for curious people and emerging performers. All experience levels are welcome.', date: 'Saturday, March 13, 2027 · 10:00 AM', endDate: 'Ends Saturday, March 13 · 02:00 PM', venue: 'Nairobi Arts Centre', address: 'Kilimani, Nairobi, Kenya', mapQuery: 'Nairobi Arts Centre Kilimani', posterClass: 'poster-voice', posterKicker: 'HARK ANGEL FILMS WORKSHOP', posterTitle: 'FIND\nYOUR\nVOICE', posterSubtitle: 'A theatre lab for\ncurious people', posterFooter: 'ALL LEVELS WELCOME', tickets: ticketOptions(800)
    },
    {
      id: 'after-the-rain', title: 'After the Rain', category: 'Theatre', subtitle: 'Some things only grow in the dark', organizer: 'Hark Angel Films',
      description: 'A new play about change, resilience and what begins after everything falls apart.', date: 'Friday, March 19, 2027 · 07:00 PM', endDate: 'Ends Friday, March 19 · 09:30 PM', venue: 'Kenya National Theatre', address: 'Harry Thuku Road, Nairobi, Kenya', mapQuery: 'Kenya National Theatre Nairobi', posterClass: 'poster-rain', posterKicker: 'A NEW PLAY BY HARK ANGEL FILMS', posterTitle: 'AFTER\nTHE\nRAIN', posterSubtitle: 'Some things only\ngrow in the dark', posterFooter: '19 — 21 MARCH · NAIROBI', tickets: ticketOptions(1500)
    },
    {
      id: 'mic-check', title: 'Mic Check Nairobi', category: 'Comedy', subtitle: 'Fresh voices take the stage', organizer: 'Hark Angel Films',
      description: 'A rotating line-up of new voices and familiar faces, all taking their turn at the mic.', date: 'Saturday, March 27, 2027 · 07:30 PM', endDate: 'Ends Saturday, March 27 · 10:00 PM', venue: 'The Alchemist', address: 'Westlands Road, Nairobi, Kenya', mapQuery: 'The Alchemist Nairobi', posterClass: 'poster-mic', posterKicker: 'HARK ANGEL FILMS PRESENTS', posterTitle: 'MIC\nCHECK\nNAIROBI', posterSubtitle: 'Fresh voices take\nthe stage', posterFooter: 'ONE MIC · ALL THE LAUGHS', tickets: ticketOptions(1000)
    }
  ];
})();
