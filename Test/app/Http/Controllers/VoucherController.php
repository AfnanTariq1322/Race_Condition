<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class VoucherController extends Controller
{
     // Test method to simulate 2 users generating vouchers simultaneously
     public function testRaceCondition($method = 'no-protection')
     {
         // Clear existing vouchers for clean test
         Voucher::truncate();
         
         $results = [];
         
         // Create a true race condition by running both operations in parallel
         // We'll use a different approach - simulate the race condition by 
         // having both users read the same "last voucher" at the same time
         
         if ($method === 'no-protection') {
             // For no-protection, we'll manually create the race condition
             // by having both users get the same starting point
             $lastVoucher = Voucher::orderBy('id', 'desc')->first();
             $startingNumber = $lastVoucher ? $lastVoucher->id : 0;
             
             // Both users start with the same number (simulating race condition)
             for ($i = 1; $i <= 2; $i++) {
                 $userName = "User{$i}";
                 $nextNumber = $startingNumber + 1; // Both get same number!
                 $voucherCode = 'VOUCHER-' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
                 
                 // Add delay to simulate processing
                 usleep(50000);
                 
                 // Create TWO entries: pending and initiated
                 Voucher::create([
                     'voucher_code' => $voucherCode,
                     'user_name' => $userName,
                     'type' => 'pending'
                 ]);
                 
                 Voucher::create([
                     'voucher_code' => $voucherCode,
                     'user_name' => $userName,
                     'type' => 'initiated'
                 ]);
                 
                 $results[] = [
                     'message' => 'Voucher generated (NO PROTECTION)',
                     'voucher_code' => $voucherCode,
                     'user_name' => $userName,
                     'entries_created' => 2
                 ];
             }
         } else {
             // For protected methods, run normally
             for ($i = 1; $i <= 2; $i++) {
                 $userName = "User{$i}";
                 
                 switch ($method) {
                     case 'db-lock':
                         $response = $this->generateVoucherWithDbLock(new Request(['user_name' => $userName]));
                         break;
                     case 'cache-lock':
                         $response = $this->generateVoucherWithCacheLock(new Request(['user_name' => $userName]));
                         break;
                     default:
                         $response = response()->json(['error' => 'Invalid method'], 400);
                 }
                 
                 $results[] = json_decode($response->getContent(), true);
             }
         }
         
         return response()->json([
             'method' => $method,
             'results' => $results,
             'vouchers_in_db' => Voucher::count(),
             'all_vouchers' => Voucher::all()->toArray()
         ]);
     }
    // Method 2: DATABASE LOCK (Prevents Race Condition)
    public function generateVoucherWithDbLock(Request $request)
    {
        $userName = $request->input('user_name', 'User' . rand(1, 100));
        
        DB::beginTransaction();
        try {
            usleep(100000); // 0.1 second delay
            
            // lockForUpdate() = Database lock - only ONE process can read this
            $lastVoucher = Voucher::lockForUpdate()->orderBy('id', 'desc')->first();
            $nextNumber = $lastVoucher ? ($lastVoucher->id / 2) + 1 : 1; // Divide by 2 because we create 2 entries
            $voucherCode = 'VOUCHER-' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
            
            // Create 2 entries
            Voucher::create(['voucher_code' => $voucherCode, 'user_name' => $userName, 'type' => 'pending']);
            Voucher::create(['voucher_code' => $voucherCode, 'user_name' => $userName, 'type' => 'initiated']);
            
            DB::commit();
            
            return response()->json([
                'message' => 'Voucher generated (DB LOCK)',
                'voucher_code' => $voucherCode,
                'user_name' => $userName
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // Method 3: CACHE LOCK (Prevents Race Condition)
    public function generateVoucherWithCacheLock(Request $request)
    {
        $userName = $request->input('user_name', 'User' . rand(1, 100));
        
        // Cache::lock() = Application-level lock across servers
        $lock = Cache::lock('voucher-generation', 10);
        
        if ($lock->get()) {
            try {
                usleep(100000);
                
                $lastVoucher = Voucher::orderBy('id', 'desc')->first();
                $nextNumber = $lastVoucher ? ($lastVoucher->id / 2) + 1 : 1; // Divide by 2 because we create 2 entries
                $voucherCode = 'VOUCHER-' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
                
                // Create 2 entries
                Voucher::create(['voucher_code' => $voucherCode, 'user_name' => $userName, 'type' => 'pending']);
                Voucher::create(['voucher_code' => $voucherCode, 'user_name' => $userName, 'type' => 'initiated']);
                
                return response()->json([
                    'message' => 'Voucher generated (CACHE LOCK)',
                    'voucher_code' => $voucherCode,
                    'user_name' => $userName
                ]);
                
            } finally {
                $lock->release();
            }
        } else {
            return response()->json(['message' => 'Voucher generation in progress'], 409);
        }
    }
}
   
