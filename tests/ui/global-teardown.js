// Put the database and the uploads folder back exactly as they were before the run.
const { php } = require('./helpers/env');

module.exports = async () => {
  php(['db.php', 'restore']);
};
