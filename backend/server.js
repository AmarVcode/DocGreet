// server.js - Persistent WhatsApp Integration Daemon for DocGreet
const { default: makeWASocket, useMultiFileAuthState, DisconnectReason } = require('@whiskeysockets/baileys');
const pino = require('pino');
const mysql = require('mysql2/promise');
const fs = require('fs');
const path = require('path');
require('dotenv').config();

// Database Pool configuration
const pool = mysql.createPool({
  host: process.env.DB_HOST || 'localhost',
  user: process.env.DB_USER || 'root',
  password: process.env.DB_PASSWORD || '',
  database: process.env.DB_NAME || 'docgreet',
  waitForConnections: true,
  connectionLimit: 5,
  queueLimit: 0
});

let sock = null;
let connectionState = 'Disconnected';

// Helper to recursively delete credentials folder on session resets
function deleteFolderRecursive(directoryPath) {
    if (fs.existsSync(directoryPath)) {
        fs.readdirSync(directoryPath).forEach((file) => {
            const curPath = path.join(directoryPath, file);
            if (fs.lstatSync(curPath).isDirectory()) {
                deleteFolderRecursive(curPath);
            } else {
                fs.unlinkSync(curPath);
            }
        });
        fs.rmdirSync(directoryPath);
    }
}

// Main socket initializer
async function startSock() {
    console.log('Initializing WhatsApp Socket...');
    const { state, saveCreds } = await useMultiFileAuthState('auth_info_baileys');
    
    sock = makeWASocket({
        auth: state,
        printQRInTerminal: true,
        logger: pino({ level: 'silent' })
    });

    sock.ev.on('creds.update', saveCreds);

    // Track connection state and QR codes
    sock.ev.on('connection.update', async (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            console.log('New WhatsApp QR code received.');
            connectionState = 'Connecting';
            try {
                await pool.query(
                    "UPDATE whatsapp_settings SET session_status = 'Connecting', qr_code_text = ? WHERE id = 1",
                    [qr]
                );
            } catch (err) {
                console.error('Database error saving QR code:', err);
            }
        }

        if (connection === 'close') {
            connectionState = 'Disconnected';
            const shouldReconnect = lastDisconnect?.error?.output?.statusCode !== DisconnectReason.loggedOut;
            console.log(`Connection closed. Reason: ${lastDisconnect?.error?.message || 'Unknown'}. Reconnecting: ${shouldReconnect}`);

            try {
                await pool.query(
                    "UPDATE whatsapp_settings SET session_status = 'Disconnected', qr_code_text = NULL WHERE id = 1"
                );
            } catch (err) {
                console.error('Database error resetting connection status:', err);
            }

            if (shouldReconnect) {
                setTimeout(startSock, 5000);
            } else {
                console.log('Logged out of WhatsApp. Waiting for manual reset.');
                deleteFolderRecursive('auth_info_baileys');
            }
        } else if (connection === 'open') {
            console.log('WhatsApp connection successfully established!');
            connectionState = 'Connected';
            try {
                await pool.query(
                    "UPDATE whatsapp_settings SET session_status = 'Connected', qr_code_text = NULL WHERE id = 1"
                );
            } catch (err) {
                console.error('Database error setting status to Connected:', err);
            }
        }
    });

    // Chatbot auto-reply responder
    sock.ev.on('messages.upsert', async (m) => {
        const message = m.messages[0];
        if (!message.message || message.key.fromMe) return;

        const jid = message.key.remoteJid;
        const text = message.message.conversation || 
                     (message.message.extendedTextMessage && message.message.extendedTextMessage.text) || 
                     "";
        
        const cleanText = text.trim().toLowerCase();
        
        // Chatbot logic
        if (cleanText === 'hi' || cleanText === 'hello') {
            console.log(`Chatbot triggered by greeting from ${jid}`);
            const greeting = "Hello! Welcome to DocGreet Clinic. 👋\n\nPlease reply with the number of your choice:\n1️⃣ Clinic Operating Hours\n2️⃣ Location & Directions";
            await sock.sendMessage(jid, { text: greeting });
        } else if (cleanText === '1') {
            console.log(`Chatbot sending clinic hours to ${jid}`);
            const hours = "🏥 *DocGreet Clinic Hours:*\n\n📅 Monday - Friday: 9:00 AM - 5:00 PM\n📅 Saturday: 9:00 AM - 1:00 PM\n📅 Sunday & Public Holidays: Closed";
            await sock.sendMessage(jid, { text: hours });
        } else if (cleanText === '2') {
            console.log(`Chatbot sending directions to ${jid}`);
            const directions = "📍 *DocGreet Clinic Address:*\n123 Health Avenue, Suite 400, Clinical Plaza\n\n🗺️ *Google Maps Link:*\nhttps://maps.google.com/?q=DocGreet+Clinic";
            await sock.sendMessage(jid, { text: directions });
        }
    });
}

// 5-second tick worker (message queue consumer and settings reset watcher)
setInterval(async () => {
    // 1. Check for receptionist reset command
    try {
        const [settings] = await pool.query("SELECT qr_code_text FROM whatsapp_settings WHERE id = 1 LIMIT 1");
        if (settings.length > 0 && settings[0].qr_code_text === 'RESET') {
            console.log("Receptionist requested session reset. Tearing down connection...");
            
            // Clear settings in DB
            await pool.query("UPDATE whatsapp_settings SET session_status = 'Disconnected', qr_code_text = NULL WHERE id = 1");
            
            // Close active connection
            if (sock) {
                try {
                    sock.end();
                } catch (e) {}
            }
            
            // Delete auth folder
            deleteFolderRecursive('auth_info_baileys');
            console.log("Credentials cleared. Rebooting socket...");
            
            setTimeout(startSock, 2000);
            return;
        }
    } catch (err) {
        console.error("Error checking database reset state:", err);
    }

    // 2. Consume Pending WhatsApp Message Queue (Only if Connected)
    if (connectionState !== 'Connected') {
        return;
    }

    try {
        const [pending] = await pool.query(
            "SELECT id, phone, message FROM message_queue WHERE status = 'Pending' ORDER BY id ASC LIMIT 5"
        );

        for (const msg of pending) {
            const cleanPhone = msg.phone.replace(/[^0-9]/g, '');
            const jid = `${cleanPhone}@s.whatsapp.net`;

            console.log(`Transmitting queued message to ${jid}...`);

            try {
                await sock.sendMessage(jid, { text: msg.message });
                await pool.query("UPDATE message_queue SET status = 'Sent' WHERE id = ?", [msg.id]);
                console.log(`Message ID ${msg.id} sent successfully.`);
            } catch (err) {
                console.error(`Failed to deliver message ID ${msg.id}:`, err);
                await pool.query("UPDATE message_queue SET status = 'Failed' WHERE id = ?", [msg.id]);
            }
        }
    } catch (err) {
        console.error("Error consuming message queue:", err);
    }
}, 5000);

// Initialize Socket
startSock().catch(err => console.error("Unhandled boot error:", err));
