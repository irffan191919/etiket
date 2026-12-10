// Snapshot the database before the UI tests run.
const { php } = require('./helpers/env');

module.exports = async () => {
  php(['db.php', 'snapshot']);
};
