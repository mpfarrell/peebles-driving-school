// ==========================================================================
// js/reviews.js — Single Source of Truth for Reviews (index.html & reviews.html)
//
// HOW TO UPDATE:
//   1. Edit 'rating', 'stars', or 'googleProfileUrl' at the top if needed.
//   2. Paste new review objects at the top of 'items' so newest appear first.
//   3. Save this file — index.html and reviews.html update automatically.
//
//  ****************************************************************************************
//  *                                                                                      *
//  * WARNING! WARNING! WARNING!                                                           *
//  *                                                                                      *
//  * DO NOT USE SINGLE QUOTES FOR REVIEW TEXT UNLESS YOU WANT TO SCREW THIS FILE UP!!!    * 
//  *                                                                                      *
//  * MAKE SURE YOU USE A BACKTICK CHARACTER - THIS ONE >>>>> `                            *
//  * TO WRAP THE REVIEW TEXT OTHERWISE ANY LINE BREAKS OR APOSTROPHES WILL BREAK          *
//  * THE REVIEW LOGIC. CONSIDER YOURSELF WARNED....                                       *
//  *                                                                                      *
//  ****************************************************************************************
// ==========================================================================

window.PDS_REVIEWS = {
  active: true,                // true = show floating hero badge on index.html; false = hide it
  rating: '5.0',               // Overall score shown on hero badge & reviews.html banner
  stars: 5,                    // Number of filled stars (1–5) shown on hero badge & reviews.html banner
  reviewCountOverride: 11,   // Leave null to count 'items' automatically, or set a number (e.g. 9)
  perPage: 6,                  // Reviews shown per page on reviews.html (pagination hides automatically if total <= perPage)
  googleProfileUrl: 'https://www.google.com/search?q=Peebles+Driving+School',
  reviewsPageUrl: 'reviews.html',

  items: [
        {
        author: 'Gill Ross',
        date: 'December 2026',
        category: 'Manual',
        stars: 5,
        text: `Highly recommend Ian Cross`
    },

    {
        author: 'Ruhan Khan Sunny',
        date: 'November 2026',
        category: 'Automatic',
        stars: 5,
        text: `I would like to say a big thank you to Peebles Driving School and especially my instructor, Martin, for helping me pass my driving test! 
        Martin is an excellent instructor – very patient, friendly, supportive and professional. 
        He explained everything clearly, helped me improve my driving skills and gave me the confidence I needed to pass my test.
        I really appreciate all his hard work, guidance and encouragement throughout my lessons.
        Highly recommend Peebles Driving School and Martin to anyone looking to learn to drive.
        Thank you so much, Martin!
        Sunny 🚗🎉`
    },
    
    {
        author: 'Morty',
        date: 'July 2026',
        category: 'Practice Makes Perfect Book',
        stars: 5,
        text: `I highly recommend Peebles Driving School! I read Ian’s book, 'Practice Makes Perfect,' and it completely changed how I look at the road. 
        It made general driving concepts and positioning so much easier to understand. 
        Combining the book's layout advice with excellent local instruction made a massive difference in my confidence. 
        If you are learning to drive in the area, this is absolutely the best place to go.`
    },
    {
        author: 'Viacheslav',
        date: 'August 2026',
        category: 'Automatic',
        stars: 5,
        text: `I couldn’t recommend Martin enough. I started my driving lessons with absolutely ZERO driving experience - I had never properly driven a car before. Today, I passed my practical driving test in Galashiels! Martin is an excellent instructor - patient, calm, professional and brilliant at explaining everything in a simple and understandable way. Starting completely from scratch, he helped me build my confidence step by step and spent extra time working on the things I found most difficult, especially roundabouts and more complicated road situations.
        English is not my first language and my English isn’t perfect, but this was never a problem during our lessons. Martin always made sure I understood everything and explained things clearly and patiently whenever I needed it.
        What I appreciated most was that Martin didn’t just teach me how to pass the test - he taught me how to actually drive safely and confidently on my own. Whenever I was nervous or made mistakes, he stayed calm, explained exactly what went wrong and helped me improve without adding unnecessary pressure.
        I went from Zero driving experience to Passing my practical test in Galashiels, and I’m genuinely very grateful for all the time, patience, help and support Martin gave me throughout the whole process.
        If you’re looking for AUTOMATIC DRIVING LESSONS in PEEBLES, GALASHIELS or the surrounding areas, I absolutely recommend MARTIN. Brilliant instructor and genuinely a great person. Thank you for everything, Martin! 🚗🎉🙌`
    },

        {
        author: 'Ben Khalifah',
        date: 'September 2026',
        category: 'Automatic',
        stars: 5,
        text: `I had an excellent experience taking my automatic driving lessons with Martin. He is very friendly and great chat and is a superb instructor. He helped me fix some bad habits I had built up from before and made me feel confident going into my test in Peebles. The service was easy to book and suited my schedule. The car was great- a renault zoe with  30k miles.
        I highly recommend peebles driving school and my instructor Martin.`
    },

    {
        author: 'Matthew',
        date: 'December 2026',
        category: 'Manual',
        stars: 5,
        text: `Ian at Peebles Driving School was extremely patient, understanding and supportive with our son Harrison, giving him the confidence he needed to pass his driving test. We really appreciate Ian’s guidance, encouragement and calm approach throughout his lessons. We would highly recommend Ian and Peebles Driving School to anyone looking to learn to drive. Thank you, Ian!`
    },

    {
        author: 'Phoebe_.Black_.',
        date: 'December 2026',
        category: 'automatic',
        stars: 5,
        text: `I couldn’t recommend this driving school enough! The flexibility with lesson times made it so easy to fit lessons around my other commitments like school.
        My instructor was very patient, supportive and encouraging throughout. I’ve always felt comfortable, never pressured, and confident to ask questions and make mistakes while learning. The reassurance and support have made such a difference to my confidence with driving.
        I’ve had such a positive experience and would 100% recommend to anyone looking for a friendly, supportive driving school.`
    },

    {
        author: 'Emma',
        date: 'December 2026',
        category: 'automatic',
        stars: 5,
        text: `I would highly recommend Peebles Driving School and my instructor Martin to anyone looking to learn to drive an automatic.
        Martin is friendly, patient and supportive and always made me feel comfortable asking questions (no matter how silly they seemed!) and learning from my mistakes. Throughout my lessons, he explained everything clearly, gave me helpful advice and demonstrations, and took the time to go over anything I was unsure of. His encouragement and reassurance really helped me build my confidence, not only for my test but also for driving independently in the future.
        Thank you so much for everything Martin!! 🚗`
    },

        {
        author: 'Lidia Tpot',
        date: 'December 2026',
        category: 'automatic',
        stars: 5,
        text: `Massive thank you to Martin at Peebles Driving School for helping me pass my test in Galashiels! He is a professional, knowledgeable, genuine and down-to-earth instructor.
        He has loads of patience and a brilliant sense of humour, which took all the stress out of learning and actually made lessons enjoyable.
        What I really liked is that he doesn't just teach you to pass the exam, he teaches you how to drive properly on real roads and be confident.
        He’s completely honest, never drags lessons out, and just wants to see you do well. Couldn't have asked for a better instructor! Highly recommended`
    },
    // Add new reviews here using the same format:
    // {
    //   author: 'Pupil Name',
    //   date: 'December 2026',
    //   category: ''                            // Free text but recommend one of automatic, manual, pass plus, mock test, practice makes perfect book, refresher, motorway / dual carriageway
    //   stars: 5,
    //   text: `Your review text here...`        // WARNNG - make sure to use backticks AND NOT quotation marks as syntax will get screwed for multi-line reviews
    // },
  ],

  // Automatic helpers (Do not edit below this line)
  get totalCount() {
    return this.reviewCountOverride !== null ? this.reviewCountOverride : this.items.length;
  },
  renderStars(count) {
    const n = Math.max(0, Math.min(5, Math.round(Number(count) || 0)));
    return '★'.repeat(n) + '☆'.repeat(5 - n);
  }
};